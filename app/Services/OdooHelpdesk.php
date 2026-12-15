<?php

namespace App\Services;

use App\Models\User;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use UnexpectedValueException;

class OdooHelpdesk
{
    public function isConfigured(): bool
    {
        $url = config('services.odoo_helpdesk.url');
        $teamId = config('services.odoo_helpdesk.team_id');

        return is_string($url)
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https'
            && filled(config('services.odoo_helpdesk.api_key'))
            && filled(config('services.odoo_helpdesk.team_name'))
            && (blank($teamId) || filter_var($teamId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false);
    }

    public function createTicket(User $user, string $subject, string $description): int
    {
        $teamId = $this->teamId();
        $partnerId = $this->partnerId($user, createIfMissing: true);

        return $this->create('helpdesk.ticket', [[
            'name' => $subject,
            'description' => nl2br(e($description), false),
            'partner_id' => $partnerId,
            'team_id' => $teamId,
            'kanban_state' => 'blocked',
        ]])[0];
    }

    /**
     * @return array{open: list<array{id: int, reference: ?string, subject: string, stage: ?string, date: ?string}>, closed: list<array{id: int, reference: ?string, subject: string, stage: ?string, date: ?string}>}
     */
    public function ticketsFor(User $user): array
    {
        $partnerId = $this->partnerId($user, createIfMissing: false);
        if ($partnerId === null) {
            return ['open' => [], 'closed' => []];
        }

        $teamId = $this->teamId();

        return [
            'open' => $this->findTickets($teamId, $partnerId, closed: false),
            'closed' => $this->findTickets($teamId, $partnerId, closed: true),
        ];
    }

    public function portalUrlFor(User $user, int $ticketId): ?string
    {
        $partnerId = $this->partnerId($user, createIfMissing: false);
        if ($partnerId === null || ! $this->ticketExistsFor($ticketId, $this->teamId(), $partnerId)) {
            return null;
        }

        $path = $this->call('helpdesk.ticket', 'get_portal_url', ['ids' => [$ticketId]]);
        if (! is_string($path) || ! preg_match('~\A/my/ticket/'.$ticketId.'\?access_token=[a-zA-Z0-9_-]+\z~', $path)) {
            throw new UnexpectedValueException('Odoo a renvoyé un lien portail inattendu.');
        }

        return rtrim(config('services.odoo_helpdesk.url'), '/').$path;
    }

    public function resolveTicket(User $user, int $ticketId): bool
    {
        $partnerId = $this->partnerId($user, createIfMissing: false);
        if ($partnerId === null) {
            return false;
        }

        $teamId = $this->teamId();

        return Cache::lock("odoo-helpdesk-resolve:{$teamId}:{$partnerId}:{$ticketId}", 75)
            ->block(5, function () use ($ticketId, $teamId, $partnerId): bool {
                if (! $this->ticketExistsFor($ticketId, $teamId, $partnerId, closed: false)) {
                    return $this->ticketExistsFor($ticketId, $teamId, $partnerId, closed: true);
                }

                $stages = $this->call('helpdesk.stage', 'search', [
                    'domain' => [['team_ids', 'in', [$teamId]], ['fold', '=', true]],
                    'order' => 'sequence asc, id asc',
                    'limit' => 1,
                ]);
                if ($stages === []) {
                    throw new DomainException('Aucune étape de clôture n’est configurée pour cette équipe dans Odoo.');
                }

                $stageId = $stages[0] ?? null;
                if (! is_int($stageId) || $stageId < 1 || $stages !== [$stageId]) {
                    throw new UnexpectedValueException('Odoo a renvoyé une étape de clôture inattendue.');
                }

                $resolved = $this->call('helpdesk.ticket', 'write', [
                    'ids' => [$ticketId],
                    'vals' => ['stage_id' => $stageId],
                ]);
                if ($resolved !== true) {
                    throw new UnexpectedValueException('Odoo n’a pas confirmé la résolution du ticket.');
                }

                return true;
            });
    }

    private function ticketExistsFor(int $ticketId, int $teamId, int $partnerId, ?bool $closed = null): bool
    {
        $domain = [['id', '=', $ticketId], ['team_id', '=', $teamId], ['partner_id', '=', $partnerId]];
        if ($closed !== null) {
            $domain[] = ['stage_id.fold', '=', $closed];
        }

        $ticketIds = $this->call('helpdesk.ticket', 'search', [
            'domain' => $domain,
            'context' => ['active_test' => $closed === false],
        ]);
        if ($ticketIds === []) {
            return false;
        }
        if ($ticketIds !== [$ticketId]) {
            throw new UnexpectedValueException('Odoo a renvoyé un ticket hors du périmètre attendu.');
        }

        return true;
    }

    /**
     * @return list<array{id: int, reference: ?string, subject: string, stage: ?string, date: ?string}>
     */
    private function findTickets(int $teamId, int $partnerId, bool $closed): array
    {
        $parameters = [
            'domain' => [['team_id', '=', $teamId], ['partner_id', '=', $partnerId], ['stage_id.fold', '=', $closed]],
            'fields' => ['id', 'ticket_ref', 'name', 'stage_id', 'create_date', 'close_date', 'partner_id', 'team_id'],
            'order' => $closed ? 'close_date desc nulls last, id desc' : 'create_date desc, id desc',
            'context' => ['lang' => 'fr_FR'],
        ];

        if ($closed) {
            $parameters['limit'] = 5;
            $parameters['context']['active_test'] = false;
        }

        $records = $this->call('helpdesk.ticket', 'search_read', $parameters);
        if (! is_array($records) || ! array_is_list($records)) {
            throw new UnexpectedValueException('Odoo a renvoyé une liste de tickets invalide.');
        }

        $tickets = [];
        foreach ($records as $record) {
            if (($record['partner_id'][0] ?? null) !== $partnerId || ($record['team_id'][0] ?? null) !== $teamId
                || ! is_int($record['id'] ?? null) || $record['id'] < 1 || ! is_string($record['name'] ?? null)) {
                throw new UnexpectedValueException('Odoo a renvoyé un ticket hors du périmètre attendu.');
            }

            $date = $record[$closed ? 'close_date' : 'create_date'] ?? null;
            $stage = is_array($record['stage_id'] ?? null) ? ($record['stage_id'][1] ?? null) : null;
            $tickets[] = [
                'id' => $record['id'],
                'reference' => is_string($record['ticket_ref'] ?? null) ? ltrim($record['ticket_ref'], '#') : null,
                'subject' => $record['name'],
                'stage' => is_string($stage) && trim($stage) !== '' ? $stage : null,
                'date' => is_string($date) && preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $date)
                    ? Date::parse($date, 'UTC')->setTimezone('Europe/Paris')->format('d/m/Y à H:i')
                    : null,
            ];
        }

        return $tickets;
    }

    private function partnerId(User $user, bool $createIfMissing): ?int
    {
        $email = Str::lower(trim($user->email));

        return Cache::lock('odoo-helpdesk-partner:'.hash('sha256', $email), 75)->block(5, function () use ($user, $email, $createIfMissing): ?int {
            $storedId = $user->refresh()->odoo_partner_id;

            if ($storedId !== null) {
                $storedContact = $this->findPartners($email, $storedId);
                if ($storedContact !== []) {
                    return $storedId;
                }
            }

            $contacts = $this->findPartners($email);
            if (isset($contacts[1]) && $contacts[0]['active'] === $contacts[1]['active']) {
                throw new DomainException('Plusieurs contacts Odoo correspondent à votre adresse SSO. Demandez au support de vérifier ces contacts.');
            }

            if ($contacts === [] && ! $createIfMissing) {
                return null;
            }

            $partnerId = $contacts[0]['id'] ?? $this->create('res.partner', [[
                'name' => $user->name,
                'email' => $email,
                'type' => 'contact',
            ]])[0];

            $user->odoo_partner_id = $partnerId;
            $user->save();

            return $partnerId;
        });
    }

    /** @return list<array{id: int, active: bool}> */
    private function findPartners(string $email, ?int $partnerId = null): array
    {
        $domain = [['email_normalized', '=', $email]];
        if ($partnerId !== null) {
            $domain[] = ['id', '=', $partnerId];
            $domain[] = ['active', '=', true];
        }

        $partners = $this->call('res.partner', 'search_read', [
            'context' => ['active_test' => false],
            'domain' => $domain,
            'fields' => ['id', 'active'],
            'order' => 'active desc, id asc',
            'limit' => 2,
        ]);

        if (! is_array($partners) || ! array_is_list($partners) || count($partners) > 2) {
            throw new UnexpectedValueException('Odoo a renvoyé une liste de contacts invalide.');
        }

        foreach ($partners as $partner) {
            if (! is_int($partner['id'] ?? null) || $partner['id'] < 1 || ! is_bool($partner['active'] ?? null)
                || ($partnerId !== null && ($partner['id'] !== $partnerId || ! $partner['active']))) {
                throw new UnexpectedValueException('Odoo a renvoyé un contact inattendu.');
            }
        }

        return $partners;
    }

    private function teamId(): int
    {
        $configuredId = config('services.odoo_helpdesk.team_id');
        $name = config('services.odoo_helpdesk.team_name');
        $domain = [['name', '=', $name], ['active', '=', true]];

        if (filled($configuredId)) {
            $domain[] = ['id', '=', (int) $configuredId];
        }

        $teams = $this->call('helpdesk.team', 'search_read', [
            'domain' => $domain,
            'fields' => ['id', 'name'],
            'limit' => 2,
        ]);
        $teamId = $teams[0]['id'] ?? null;

        if (! is_array($teams) || count($teams) !== 1
            || ! is_int($teamId) || $teamId < 1 || ($teams[0]['name'] ?? null) !== $name
            || (filled($configuredId) && $teamId !== (int) $configuredId)) {
            throw new UnexpectedValueException('Odoo n’a pas identifié une seule équipe Helpdesk active.');
        }

        return $teamId;
    }

    /** @param  list<UploadedFile>  $files */
    public function attachFiles(int $ticketId, array $files): void
    {
        if ($files === []) {
            return;
        }

        $attachments = [];

        foreach ($files as $file) {
            $attachments[] = [
                'name' => Str::limit($file->getClientOriginalName(), 200, ''),
                'type' => 'binary',
                'datas' => base64_encode($file->get()),
                'res_model' => 'helpdesk.ticket',
                'res_id' => $ticketId,
                'public' => false,
            ];
        }

        $this->create('ir.attachment', $attachments);
    }

    /**
     * @param  list<array<string, bool|int|string>>  $records
     * @return list<int>
     */
    private function create(string $model, array $records): array
    {
        $ids = $this->call($model, 'create', ['vals_list' => $records]);

        if (! is_array($ids) || ! array_is_list($ids) || count($ids) !== count($records)) {
            throw new UnexpectedValueException('Odoo n’a pas confirmé le nombre de créations demandé.');
        }

        foreach ($ids as $id) {
            if (! is_int($id) || $id < 1) {
                throw new UnexpectedValueException('Odoo a renvoyé un identifiant de création invalide.');
            }
        }

        return $ids;
    }

    /** @param  array<string, mixed>  $parameters */
    private function call(string $model, string $method, array $parameters): mixed
    {
        $request = Http::baseUrl(rtrim(config('services.odoo_helpdesk.url'), '/'))
            ->asJson()
            ->acceptJson()
            ->withToken(config('services.odoo_helpdesk.api_key'))
            ->withoutRedirecting()
            ->connectTimeout(5)
            ->timeout(20);

        $database = config('services.odoo_helpdesk.database');
        if (filled($database)) {
            $request->withHeaders(['X-Odoo-Database' => $database]);
        }

        $response = $request->post('/json/2/'.$model.'/'.$method, $parameters)->throw();
        if (! $response->successful()) {
            throw new UnexpectedValueException('Statut de réponse JSON-2 inattendu.');
        }

        return $response->json();
    }
}

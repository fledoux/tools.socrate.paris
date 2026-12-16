<?php

namespace App\Http\Controllers;

use App\Services\OdooHelpdesk;
use App\Services\SupportRequestForm;
use DomainException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use UnexpectedValueException;

class SupportRequestController extends Controller
{
    public function index(): View
    {
        return view('support.request', (new SupportRequestForm)->viewData());
    }

    public function history(Request $request, OdooHelpdesk $helpdesk): Response
    {
        $tickets = ['open' => [], 'closed' => []];
        $error = null;

        if (! $helpdesk->isConfigured()) {
            $error = 'La consultation des demandes est temporairement indisponible.';
        } else {
            try {
                $tickets = $helpdesk->ticketsFor($request->user());
            } catch (DomainException $exception) {
                $error = $exception->getMessage();
            } catch (ConnectionException|RequestException|UnexpectedValueException|LockTimeoutException $exception) {
                Log::warning('La consultation des demandes d’assistance dans Odoo a échoué.', [
                    'exception_type' => $exception::class,
                    'http_status' => $exception instanceof RequestException ? $exception->response->status() : null,
                ]);
                $error = 'Vos demandes n’ont pas pu être chargées. Réessayez dans quelques instants.';
            }
        }

        return response()->view('support.history', ['tickets' => $tickets, 'error' => $error], 200, [
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function portal(Request $request, OdooHelpdesk $helpdesk, string $ticket): RedirectResponse
    {
        $ticketId = filter_var($ticket, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($ticketId === false, 404);

        $error = 'Le lien vers votre demande est temporairement indisponible. Réessayez dans quelques instants.';
        if (! $helpdesk->isConfigured()) {
            return to_route('support-request.history')->withErrors(['support_portal' => $error]);
        }

        try {
            $url = $helpdesk->portalUrlFor($request->user(), $ticketId);
        } catch (DomainException|ConnectionException|RequestException|UnexpectedValueException|LockTimeoutException $exception) {
            Log::warning('L’ouverture de la demande d’assistance dans le portail Odoo a échoué.', [
                'ticket_id' => $ticketId,
                'exception_type' => $exception::class,
                'http_status' => $exception instanceof RequestException ? $exception->response->status() : null,
            ]);

            return to_route('support-request.history')->withErrors(['support_portal' => $error]);
        }

        abort_if($url === null, 404);

        return redirect()->away($url, 303, [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function resolve(Request $request, OdooHelpdesk $helpdesk, string $ticket): RedirectResponse
    {
        $ticketId = filter_var($ticket, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($ticketId === false, 404);

        $history = to_route('support-request.history', status: 303);
        $error = 'Odoo n’a pas confirmé la résolution de votre demande. Consultez son statut avant de réessayer.';
        if (! $helpdesk->isConfigured()) {
            return $history->withErrors(['support_resolve' => 'La résolution des demandes est temporairement indisponible.']);
        }

        try {
            $resolved = $helpdesk->resolveTicket($request->user(), $ticketId);
        } catch (DomainException $exception) {
            return $history->withErrors(['support_resolve' => $exception->getMessage()]);
        } catch (ConnectionException|RequestException|UnexpectedValueException|LockTimeoutException $exception) {
            Log::warning('La résolution de la demande d’assistance dans Odoo n’a pas été confirmée.', [
                'ticket_id' => $ticketId,
                'exception_type' => $exception::class,
                'http_status' => $exception instanceof RequestException ? $exception->response->status() : null,
            ]);

            return $history->withErrors(['support_resolve' => $error]);
        }

        abort_unless($resolved, 404);

        return $history->with('support_resolved', 'La demande a été marquée comme résolue.');
    }

    public function store(Request $request, OdooHelpdesk $helpdesk): RedirectResponse
    {
        $form = SupportRequestForm::fromSubmission($request);
        if (! $helpdesk->isConfigured()) {
            return redirect()->to($form->returnUrl())->withInput()->withErrors(['support' => 'L’envoi au support informatique est temporairement indisponible.']);
        }

        $validator = Validator::make($request->all(), [
            'request_token' => ['required', 'string', Rule::in([(string) $request->session()->get($form->tokenKey())])],
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:10000'],
            'attachments' => ['sometimes', 'array', 'max:3'],
            'attachments.*' => ['bail', 'required', 'file', 'max:2048', 'mimes:pdf,png,jpg,jpeg,webp,txt,log,docx,xlsx', 'extensions:pdf,png,jpg,jpeg,webp,txt,log,docx,xlsx'],
        ], [
            'request_token.*' => 'Ce formulaire a expiré ou a déjà été envoyé.',
            'subject.required' => $form->isArticleQuestion() ? 'Renseignez l’objet de votre question.' : 'Renseignez l’objet de la demande.',
            'subject.string' => 'L’objet doit être du texte.',
            'subject.max' => 'L’objet est limité à 180 caractères.',
            'description.required' => $form->isArticleQuestion() ? 'Saisissez votre question.' : 'Décrivez votre problème.',
            'description.string' => $form->isArticleQuestion() ? 'La question doit être du texte.' : 'La description doit être du texte.',
            'description.max' => $form->isArticleQuestion() ? 'La question est limitée à 10 000 caractères.' : 'La description est limitée à 10 000 caractères.',
            'attachments.array' => 'Sélectionnez des fichiers en pièces jointes.',
            'attachments.max' => 'Vous pouvez joindre trois fichiers au maximum.',
            'attachments.*.max' => 'Chaque pièce jointe est limitée à 2 Mo.',
            'attachments.*.uploaded' => 'Une pièce jointe n’a pas pu être téléversée. Vérifiez la limite de 2 Mo par fichier.',
            'attachments.*.mimes' => 'Le format d’une pièce jointe n’est pas pris en charge.',
            'attachments.*.extensions' => 'L’extension d’une pièce jointe n’est pas prise en charge.',
        ]);

        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($form->returnUrl());
        }

        $validated = $validator->validated();
        $request->session()->forget($form->tokenKey());
        $description = $form->description($validated['description']);

        try {
            $ticketId = $helpdesk->createTicket($request->user(), $validated['subject'], $description);
        } catch (DomainException|LockTimeoutException $exception) {
            return redirect()->to($form->returnUrl())->withInput()->withErrors([
                'support' => $exception instanceof DomainException
                    ? $exception->getMessage()
                    : 'La recherche de votre contact Odoo est déjà en cours. Réessayez dans quelques instants.',
            ]);
        } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
            Log::warning('La création de la demande d’assistance dans Odoo n’a pas été confirmée.', [
                'exception_type' => $exception::class,
                'http_status' => $exception instanceof RequestException ? $exception->response->status() : null,
            ]);

            return redirect()->to($form->returnUrl())->withInput()->withErrors([
                'support' => 'Odoo n’a pas confirmé la création du ticket. Vérifiez auprès du support avant d’envoyer la même demande à nouveau.',
            ]);
        }

        $confirmation = redirect()->to($form->returnUrl())->with('support_ticket_id', $ticketId);

        try {
            $helpdesk->attachFiles($ticketId, array_values($validated['attachments'] ?? []));
        } catch (ConnectionException|RequestException|UnexpectedValueException|FileNotFoundException $exception) {
            Log::warning('L’ajout des pièces jointes au ticket Odoo n’a pas été confirmé.', [
                'ticket_id' => $ticketId,
                'exception_type' => $exception::class,
                'http_status' => $exception instanceof RequestException ? $exception->response->status() : null,
            ]);

            $confirmation->with('support_attachment_warning', true);
        }

        return $confirmation;
    }
}

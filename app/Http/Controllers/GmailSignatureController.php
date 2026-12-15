<?php

namespace App\Http\Controllers;

use App\Services\GmailSignature;
use App\Services\GoogleWorkspaceDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class GmailSignatureController extends Controller
{
    public function index(Request $request): View
    {
        return view('signature.index', ['templates' => array_keys($this->templates()), 'profile' => $request->user()]);
    }

    public function saveProfile(Request $request): JsonResponse
    {
        $this->persistProfile($request, $this->validatedProfile($request, array_keys($this->templates())));

        return response()->json(['message' => 'Votre profil a été enregistré.']);
    }

    public function preview(Request $request): JsonResponse
    {
        [$html] = $this->renderSignature($request);

        return response()->json(['html' => $html]);
    }

    public function deploy(Request $request, GmailSignature $gmail, GoogleWorkspaceDirectory $directory): JsonResponse
    {
        [$html, $data] = $this->renderSignature($request);
        $email = $data['email'];
        $this->persistProfile($request, $data);

        try {
            $savedHtml = $gmail->deploy($email, $html);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            Log::warning('Échec de l’écriture de la signature Gmail.', ['exception_type' => $exception::class]);

            return response()->json(['message' => 'L’installation de votre signature dans Gmail n’a pas pu être confirmée. Si le problème persiste, contactez votre service informatique.'], 502);
        }

        try {
            $verified = $gmail->verify($email, $savedHtml);
        } catch (Throwable $exception) {
            Log::warning('Échec de la relecture de la signature Gmail.', ['exception_type' => $exception::class]);
            $verified = false;
        }

        $result = [
            'verified' => $verified,
            'message' => $verified
                ? 'Votre signature a été installée et vérifiée dans Gmail.'
                : 'Gmail a accepté la mise à jour. La vérification de votre signature n’a pas abouti.',
        ];

        if ($verified) {
            try {
                $updated = $directory->update($email, $data);
                $result['directory_updated'] = $updated;
                $result['message'] .= $updated
                    ? ' Votre fiche dans l’annuaire a été mise à jour.'
                    : ' Aucune information à mettre à jour dans l’annuaire.';
            } catch (Throwable $exception) {
                Log::warning('Échec de la mise à jour de l’annuaire Google Workspace.', ['exception_type' => $exception::class, 'code' => $exception->getCode()]);
                $result['directory_updated'] = false;
                $result['message'] .= ' La mise à jour de votre fiche dans l’annuaire n’a pas pu être confirmée. Si le problème persiste, contactez votre service informatique.';
            }
        } else {
            $result['directory_updated'] = false;
            $result['message'] .= ' Votre fiche dans l’annuaire n’a pas été modifiée.';
        }

        return response()->json($result);
    }

    /**
     * @return array{string, array<string, string|null>}
     */
    private function renderSignature(Request $request): array
    {
        $templates = $this->templates();
        $data = $this->validatedProfile($request, array_keys($templates));
        $data['email'] = $request->user()->email;

        $html = trim(app('view')->file($templates[$data['template']], [
            'firstName' => $data['first_name'] ?? null,
            'lastName' => $data['last_name'] ?? null,
            'role' => $data['role'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
        ])->render());

        if ($html === '') {
            throw ValidationException::withMessages(['template' => 'Le modèle sélectionné n’a pas permis de générer la signature. Vérifiez vos informations ou choisissez un autre modèle.']);
        }

        return [$html, $data];
    }

    private function validatedProfile(Request $request, array $templates): array
    {
        return $request->validate([
            'template' => ['required', 'string', 'max:255', Rule::in($templates)],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'role' => ['required', 'string', 'max:150'],
            'phone' => [
                'bail',
                'required',
                'string',
                'regex:/\A\+33 [1-9]( [0-9]{2}){4}\z/',
                function (string $attribute, string $value, \Closure $fail): void {
                    $suffix = substr(str_replace(' ', '', $value), -8);
                    if (in_array($suffix, config('gmail-signatures.blocked_phone_suffixes'), true)) {
                        $fail(config('gmail-signatures.blocked_phone_message'));
                    }
                },
                'phone:FR',
            ],
            'address' => ['required', 'string', 'max:1000'],
        ], [
            'required' => 'Le champ :attribute est obligatoire.',
            'string' => 'Saisissez du texte dans le champ :attribute.',
            'max' => 'Le champ :attribute est limité à :max caractères.',
            'template.in' => 'Sélectionnez un modèle de signature disponible.',
            'phone.regex' => 'Saisissez votre numéro au format +33 X XX XX XX XX.',
            'phone.phone' => 'Ce numéro ne correspond pas au plan de numérotation français.',
        ], [
            'template' => 'modèle de signature',
            'first_name' => 'prénom',
            'last_name' => 'nom',
            'role' => 'fonction',
            'phone' => 'téléphone',
            'address' => 'adresse postale',
        ]);
    }

    private function persistProfile(Request $request, array $data): void
    {
        $user = $request->user();
        $user->fill(array_intersect_key($data, array_flip(['first_name', 'last_name', 'role', 'phone', 'address'])));

        if (array_key_exists('template', $data)) {
            $user->signature_template = $data['template'];
        }

        $name = trim($user->first_name.' '.$user->last_name);
        $user->name = $name !== '' ? $name : $user->email;
        $user->save();
    }

    /**
     * @return array<string, string>
     */
    private function templates(): array
    {
        $directory = resource_path('views/signature/templates');
        $templates = [];

        if (File::isDirectory($directory)) {
            foreach (File::allFiles($directory) as $file) {
                if (! $file->isLink() && str_ends_with($file->getFilename(), '.blade.php')) {
                    $key = substr($file->getRelativePathname(), 0, -strlen('.blade.php'));
                    $templates[$key] = $file->getPathname();
                }
            }

            uksort($templates, 'strnatcasecmp');
        }

        return $templates;
    }
}

<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Signature Gmail · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css"
          integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    @include('partials.font-awesome')
</head>
<body class="bg-body-tertiary">
    @include('partials.navigation')

    <main class="container py-5">
        <h1 class="h2 mb-4">Signature Gmail</h1>
        <div class="row g-4 align-items-start">
            <div class="col-lg-8">
                <form id="signature-form" class="card shadow-sm" method="post"
                      action="{{ route('gmail-signatures.preview') }}"
                      data-profile-url="{{ route('gmail-signatures.profile') }}"
                      data-deploy-url="{{ route('gmail-signatures.deploy') }}">
                    @csrf
                    <div class="card-body p-4">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label" for="first-name">Prénom <span class="text-danger" aria-hidden="true">*</span></label>
                                <input class="form-control" id="first-name" name="first_name" autocomplete="given-name" value="{{ $profile->first_name }}" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="last-name">Nom <span class="text-danger" aria-hidden="true">*</span></label>
                                <input class="form-control" id="last-name" name="last_name" autocomplete="family-name" value="{{ $profile->last_name }}" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="role">Fonction <span class="text-danger" aria-hidden="true">*</span></label>
                                <input class="form-control" id="role" name="role" autocomplete="organization-title"
                                       aria-describedby="role-help" value="{{ $profile->role }}" required>
                                <div id="role-help" class="alert alert-danger py-2 px-3 mt-2 mb-0 small">
                                    Renseignez l’intitulé officiel de votre fonction et conservez-le tel quel dans votre signature.
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="email">Adresse e-mail</label>
                                <input type="email" class="form-control bg-body-secondary text-body-secondary"
                                       id="email" value="{{ $profile->email }}" aria-describedby="email-help" readonly>
                                <div id="email-help" class="form-text">Adresse associée à votre compte professionnel.</div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="phone">Téléphone <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="tel" class="form-control" id="phone" name="phone" autocomplete="tel"
                                       pattern="\+33 [1-9]( [0-9]{2}){4}" placeholder="+33 6 61 47 80 68"
                                       aria-describedby="phone-help" value="{{ $profile->phone ?: '+33' }}" required>
                                <div id="phone-help" class="form-text">Saisissez les chiffres après +33. Les espaces s’ajoutent automatiquement.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="address">Adresse postale <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="text" class="form-control" id="address" name="address" autocomplete="street-address"
                                       value="{{ str_replace(["\r\n", "\r", "\n"], ' ', $profile->address ?? '52 rue Montmartre - 75002 Paris') }}" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="template">Modèle de signature <span class="text-danger" aria-hidden="true">*</span></label>
                                <select class="form-select" id="template" name="template" required>
                                    <option value="">Sélectionnez un modèle</option>
                                    @foreach ($templates as $template)
                                        <option value="{{ $template }}" @selected($profile->signature_template === $template)>{{ str($template)->replace(['-', '_'], ' ')->headline() }}</option>
                                    @endforeach
                                </select>
                                @if ($templates === [])
                                    <div class="form-text">Aucun modèle de signature n’est disponible.</div>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="card-footer p-4">
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-outline-primary" id="save-profile-button" type="button">
                                <i class="far fa-square-1 me-1" aria-hidden="true"></i>
                                <span class="visually-hidden">Étape 1.</span>
                                Enregistrer mon profil
                            </button>
                            <button class="btn btn-outline-primary" id="preview-button" type="submit">
                                <i class="far fa-square-2 me-1" aria-hidden="true"></i>
                                <span class="visually-hidden">Étape 2.</span>
                                Voir l’aperçu
                            </button>
                            <button class="btn btn-primary" id="deploy-button" type="button">
                                <i class="far fa-square-3 me-1" aria-hidden="true"></i>
                                <span class="visually-hidden">Étape 3.</span>
                                Installer dans Gmail
                            </button>
                            <button class="btn btn-outline-secondary" id="copy-button" type="button" disabled><i class="far fa-copy me-1" aria-hidden="true"></i> Copier le HTML</button>
                        </div>
                        <p class="alert alert-info py-2 mt-3 mb-0">
                            Utilisez <strong>Copier le HTML</strong> pour réutiliser le code de votre signature.
                            Pour appliquer votre signature à votre compte Gmail, sélectionnez <strong>Installer dans Gmail</strong>.
                        </p>
                        <div id="signature-status" class="mt-3 mb-0" role="status" hidden></div>
                        <iframe id="signature-preview" class="mt-3 w-100 rounded border bg-white"
                                height="220" title="Aperçu de la signature" sandbox hidden></iframe>
                        <div id="signature-source" class="mt-3" hidden>
                            <label class="form-label" for="signature-html">Code HTML</label>
                            <textarea class="form-control font-monospace" id="signature-html" rows="6" readonly></textarea>
                        </div>
                    </div>
                </form>
                <p class="small text-danger mt-2 mb-0">* Champ obligatoire</p>
            </div>
            <aside class="col-lg-4" aria-labelledby="signature-guide">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h2 class="h5 mb-3" id="signature-guide">Configurer votre signature Gmail</h2>
                        <ol class="ps-3 mb-3">
                            <li class="mb-2">Renseignez vos coordonnées, choisissez un modèle et sélectionnez <strong>Voir l’aperçu</strong>.</li>
                            <li class="mb-2">Si l’aperçu vous convient, sélectionnez <strong>Installer dans Gmail</strong> et attendez la confirmation.</li>
                            <li class="mb-2">Pour ajouter automatiquement votre signature à vos messages, définissez-la comme signature par défaut dans
                                <a href="https://mail.google.com/mail/#settings/general" target="_blank" rel="noopener noreferrer">Paramètres → Voir tous les paramètres → Général → Signature</a>,
                                puis sélectionnez <strong>Enregistrer les modifications</strong>.
                            </li>
                            <li>Ouvrez un <strong>nouveau message</strong> dans Gmail pour vérifier votre signature. Si nécessaire, sélectionnez-la à l’aide de l’icône en forme de stylo.</li>
                        </ol>
                        <a class="btn btn-outline-primary d-inline-flex align-items-center gap-2" href="https://mail.google.com/">
                            <img src="https://ssl.gstatic.com/ui/v1/icons/mail/rfr/gmail.ico" width="18" height="18" alt="">
                            Ouvrir Gmail
                        </a>
                    </div>
                </div>
            </aside>
        </div>
    </main>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"
            integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
    <script>
        const form = $('#signature-form');
        const profileFields = form.find('input[name]:not([type=hidden], [type=checkbox]), textarea[name], select');
        const preview = $('#signature-preview');
        const status = $('#signature-status');
        const copyButton = $('#copy-button');
        const source = $('#signature-source');
        const sourceField = $('#signature-html');
        const requestButtons = $('#save-profile-button, #preview-button, #deploy-button');
        let signatureHtml = '';

        function showStatus(message, style) {
            status.attr('class', 'alert alert-' + style + ' mt-3 mb-0').text(message).prop('hidden', false);
        }

        profileFields.on('input change', function () {
            signatureHtml = '';
            preview.removeAttr('srcdoc').prop('hidden', true);
            source.prop('hidden', true);
            sourceField.val('');
            copyButton.prop('disabled', true);
        });

        const phone = document.getElementById('phone');
        const phonePrefix = '+33';
        const blockedPhoneSuffixes = new Set(@js(config('gmail-signatures.blocked_phone_suffixes')));
        const blockedPhoneMessage = @js(config('gmail-signatures.blocked_phone_message'));
        let lastFormattedPhone = formatFrenchPhone(phone.value) ?? phonePrefix;

        function formatFrenchPhone(value) {
            const suffix = value.slice(phonePrefix.length);
            if (!value.startsWith(phonePrefix) || !/^[\d\s().-]*$/.test(suffix)) {
                return null;
            }

            const national = suffix.replace(/\D/g, '');
            if (national.length > 9 || national.startsWith('0')) {
                return null;
            }

            const groups = national.slice(1).match(/\d{1,2}/g) ?? [];
            return [phonePrefix, national[0], ...groups].filter(Boolean).join(' ');
        }

        function validatePhone() {
            phone.setCustomValidity('');
            if (phone.validity.valid && blockedPhoneSuffixes.has(phone.value.replaceAll(' ', '').slice(-8))) {
                phone.setCustomValidity(blockedPhoneMessage);
            }
        }

        function formatPhoneInput(event) {
            const { value, selectionStart } = phone;
            const formatted = value === '' ? phonePrefix : formatFrenchPhone(value);
            const nextValue = formatted ?? lastFormattedPhone;

            if (nextValue !== value) {
                const originalCaret = selectionStart ?? value.length;
                const digitsBeforeCaret = value.slice(0, originalCaret).replace(/\D/g, '').length;
                const digitPositions = [...nextValue.matchAll(/\d/g)];
                let caret = formatted === null
                    ? Math.min(originalCaret, nextValue.length)
                    : (digitPositions[digitsBeforeCaret - 1]?.index ?? phonePrefix.length - 1) + 1;

                if (event?.inputType === 'deleteContentForward' && nextValue[caret] === ' ') {
                    caret += 1;
                }

                phone.value = nextValue;
                caret = Math.max(caret, phonePrefix.length);
                phone.setSelectionRange(caret, caret);
            }

            lastFormattedPhone = nextValue;
            validatePhone();
        }

        phone.addEventListener('beforeinput', (event) => {
            const start = phone.selectionStart ?? phonePrefix.length;
            const end = phone.selectionEnd ?? start;
            const deleteAfterPrefix = start === phonePrefix.length && event.inputType === 'deleteContentForward';

            if (end <= phonePrefix.length && event.inputType.startsWith('delete') && ! deleteAfterPrefix) {
                event.preventDefault();
                return;
            }

            if (start < phonePrefix.length) {
                phone.setSelectionRange(phonePrefix.length, Math.max(phonePrefix.length, end));
            }
        });

        phone.addEventListener('paste', (event) => {
            const pasted = event.clipboardData?.getData('text').trim();
            if (!pasted?.startsWith('+')) {
                return;
            }

            event.preventDefault();
            const formatted = formatFrenchPhone(pasted);
            if (formatted !== null) {
                phone.value = formatted;
                phone.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });

        phone.addEventListener('input', formatPhoneInput);
        phone.addEventListener('change', formatPhoneInput);
        formatPhoneInput();

        function sendSignature(action) {
            const operations = {
                profile: [form.attr('data-profile-url'), 'Enregistrement du profil…'],
                preview: [form.attr('action'), 'Création de l’aperçu…'],
                deploy: [form.attr('data-deploy-url'), 'Installation de la signature dans Gmail…']
            };
            const [url, pending] = operations[action];
            const submittedFields = form.serialize();
            requestButtons.prop('disabled', true);
            showStatus(pending, 'secondary');

            $.ajax({
                url: url,
                method: 'POST',
                data: submittedFields,
                dataType: 'json'
            }).done(function (result) {
                if (action !== 'preview') {
                    showStatus(result.message, action === 'profile' || (result.verified && result.directory_updated !== false) ? 'success' : 'warning');
                    return;
                }

                if (submittedFields !== form.serialize()) {
                    status.prop('hidden', true);
                    return;
                }

                signatureHtml = result.html;
                preview.attr('srcdoc', signatureHtml).prop('hidden', false);
                copyButton.prop('disabled', false);
                status.prop('hidden', true);
            }).fail(function (response) {
                const errors = response.responseJSON?.errors;
                const message = Object.values(errors ?? {}).flat().join(' ')
                    || response.responseJSON?.message || 'L’opération n’a pas abouti. Veuillez réessayer.';
                showStatus(message, 'danger');
            }).always(function () {
                requestButtons.prop('disabled', false);
            });
        }

        form.on('submit', function (event) {
            event.preventDefault();
            sendSignature('preview');
        });

        $('#save-profile-button').on('click', function () {
            if (form[0].reportValidity()) {
                sendSignature('profile');
            }
        });

        $('#deploy-button').on('click', function () {
            const email = $('#email')[0];

            const action = 'Souhaitez-vous remplacer la signature Gmail et mettre à jour la fiche de l’annuaire pour ';

            if (form[0].reportValidity() && window.confirm(action + email.value + '\u202f?')) {
                sendSignature('deploy');
            }
        });

        copyButton.on('click', async function () {
            if (!signatureHtml) {
                return;
            }

            try {
                await navigator.clipboard.writeText(signatureHtml);
                showStatus('Code HTML copié.', 'success');
            } catch {
                source.prop('hidden', false);
                sourceField.val(signatureHtml).trigger('focus').trigger('select');
            }
        });
    </script>
</body>
</html>

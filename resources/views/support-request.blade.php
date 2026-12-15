<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Assistance informatique · {{ config('app.name') }}</title>
    @include('partials.color-mode')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css"
          integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    @include('partials.font-awesome')
</head>
<body class="bg-body-tertiary">
    @include('partials.navigation')

    <main class="container py-5">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-4">
                    <h1 class="h2 mb-0">Assistance informatique</h1>
                    <a class="btn btn-outline-primary" href="{{ route('support-request.history') }}">Mes demandes</a>
                </div>

                @if (session('support_ticket_id'))
                    <div class="alert alert-success" role="status">
                        Votre demande a été transmise au support informatique. Ticket Odoo n° {{ session('support_ticket_id') }}.
                    </div>
                    @if (session('support_attachment_warning'))
                        <div class="alert alert-warning" role="alert">
                            Le ticket a été créé, mais l’ajout des pièces jointes n’a pas pu être confirmé.
                            Indiquez le numéro du ticket au support pour transmettre les fichiers manquants.
                        </div>
                    @endif
                    <a class="btn btn-outline-primary" href="{{ route('support-request') }}">Faire une nouvelle demande</a>
                @else
                    @error('support')
                        <div class="alert alert-danger" role="alert">{{ $message }}</div>
                    @else
                        @unless ($supportAvailable)
                            <div class="alert alert-warning" role="status">L’envoi au support informatique est temporairement indisponible.</div>
                        @endunless
                    @enderror
                    @error('request_token')
                        <div class="alert alert-danger" role="alert">{{ $message }}</div>
                    @enderror

                    <form class="card" method="post" enctype="multipart/form-data" action="{{ route('support-request.store') }}">
                        @csrf
                        <input type="hidden" name="request_token" value="{{ $requestToken }}">

                        <div class="card-body p-4">
                            <div class="mb-3">
                                <label for="support-subject" class="form-label">Objet</label>
                                <input id="support-subject" name="subject" class="form-control @error('subject') is-invalid @enderror"
                                       type="text" maxlength="180" required value="{{ is_string(old('subject')) ? old('subject') : '' }}"
                                       @error('subject') aria-describedby="support-subject-error" @enderror>
                                @error('subject')
                                    <div class="invalid-feedback" id="support-subject-error">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-3">
                                <label for="support-description" class="form-label">Description</label>
                                <textarea id="support-description" name="description" class="form-control @error('description') is-invalid @enderror"
                                          rows="7" maxlength="10000" required
                                          @error('description') aria-describedby="support-description-error" @enderror>{{ is_string(old('description')) ? old('description') : '' }}</textarea>
                                @error('description')
                                    <div class="invalid-feedback" id="support-description-error">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-4">
                                <label for="support-attachments" class="form-label">Pièces jointes <span class="text-body-secondary">(facultatif)</span></label>
                                <input id="support-attachments" name="attachments[]" class="form-control @if ($errors->has('attachments') || $errors->has('attachments.*')) is-invalid @endif"
                                       type="file" multiple accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.log,.docx,.xlsx"
                                       aria-describedby="support-attachments-help">
                                <div class="form-text" id="support-attachments-help">
                                    Jusqu’à 3 fichiers de 2 Mo chacun. Formats acceptés&nbsp;: PDF, PNG, JPEG, WebP, TXT, LOG, DOCX et XLSX.
                                    @foreach (collect($errors->get('attachments*'))->flatten()->unique() as $error)
                                        <span class="d-block text-danger">{{ $error }}</span>
                                    @endforeach
                                </div>
                            </div>

                            <button class="btn btn-primary" type="submit" @disabled(! $supportAvailable)>Envoyer la demande</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </main>
</body>
</html>

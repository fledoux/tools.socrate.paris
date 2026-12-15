<p>Bonjour,</p>

<p>Nous souhaitons commander les consommables suivants pour notre équipement Xerox.</p>

<h2 style="font-size: 1.1em;">Informations sur la commande</h2>

@if (filled(config('xerox.equipment_serial')))
    <p><strong>Numéro de série de l’équipement</strong> {{ config('xerox.equipment_serial') }}</p>
@endif

<table cellpadding="0" cellspacing="0" style="border-collapse: collapse;">
    <thead>
        <tr>
            <th scope="col" style="padding: 8px 20px 8px 0; text-align: left;">Quantité</th>
            <th scope="col" style="padding: 8px 20px 8px 0; text-align: left;">Produit</th>
            <th scope="col" style="padding: 8px 0; text-align: left;">Référence</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            <tr>
                <td style="padding: 8px 20px 8px 0; vertical-align: top;"><strong>{{ $line['quantity'] }}</strong></td>
                <td style="padding: 8px 20px 8px 0; vertical-align: top;">{{ $line['name'] }}</td>
                <td style="padding: 8px 0; vertical-align: top;">{{ $line['reference'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

@if (filled($requesterName))
    <p>Commande passée par {{ $requesterName }}</p>
@endif

<h2 style="font-size: 1.1em;">Adresse de livraison</h2>

<p>
    Groupe Socrate<br>
    52 rue Montmartre<br>
    75002 Paris<br>
    France
</p>

<p>Merci de bien vouloir nous confirmer la prise en charge de cette commande ainsi que le délai de livraison prévisionnel.</p>

<p>Cordialement,<br>Le service informatique<br>Groupe Socrate</p>

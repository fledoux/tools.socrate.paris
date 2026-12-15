<table cellpadding="0" cellspacing="0" border="0"
       style="border-collapse:collapse;line-height:1.25;font-family:Arial,sans-serif;">
    <tbody>
        <tr>
            <td style="padding-right:15px;vertical-align:top;">
                <img src="https://socrate-app-842351889041-eu-west-3-an.s3.eu-west-3.amazonaws.com/signature/spintank.png"
                     alt="Spintank"
                     width="69"
                     height="69"
                     style="width:69px;height:69px;">
            </td>

            <td style="padding-top:1px;vertical-align:top;">
                <div style="font-family:Arial,sans-serif;font-size:13px;line-height:1.25;color:#000000;">

                    @if (filled($firstName ?? null) || filled($lastName ?? null))
                        <strong style="color:#0050FA;">{{ trim(($firstName ?? '').' '.($lastName ?? '')) }}</strong><br>
                    @endif

                    @if (filled($role ?? null))
                        <strong>{{ $role }}</strong><br>
                    @endif

                    @if (!empty($email))
                        <a href="mailto:{{ $email }}"
                           style="color:#1155CC;">{{ $email }}</a>
                    @endif

                    @if (!empty($phone))
                        @if (!empty($email))
                            &nbsp;|
                        @endif
                        M. <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}"
                              style="color:#9900FA;">{{ $phone }}</a>
                    @endif

                    @if (!empty($address))
                        <div>{!! nl2br(e($address)) !!}</div>
                    @endif

                </div>
            </td>
        </tr>
    </tbody>
</table>

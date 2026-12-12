<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #0f172a; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #f8fafc;">
    <span style="display: none; font-size: 1px; color: #0f172a; line-height: 1px; max-height: 0; max-width: 0; opacity: 0; overflow: hidden;">
        {{ Str::limit(strip_tags($messageContent), 100) }}
    </span>

    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background-color: #0f172a; min-height: 100vh;">
        <tr>
            <td align="center" style="padding: 40px 16px;">
                <table role="presentation" cellpadding="0" cellspacing="0" width="600" style="width: 100%; max-width: 600px; background-color: #1e293b; border: 1px solid #334155; border-radius: 16px; overflow: hidden; box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);">
                    <!-- Header -->
                    <tr>
                        <td style="padding: 28px 32px; background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); border-bottom: 1px solid #334155;">
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%">
                                <tr>
                                    <td>
                                        <h1 style="margin: 0; font-size: 20px; font-weight: 700; color: #38bdf8; letter-spacing: -0.5px;">
                                            {{ $organizationName ?: $appName }}
                                        </h1>
                                        @if($eventTitle)
                                            <p style="margin: 4px 0 0; font-size: 13px; color: #94a3b8;">
                                                Event: <strong style="color: #cbd5e1;">{{ $eventTitle }}</strong>
                                            </p>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Subject & Body -->
                    <tr>
                        <td style="padding: 32px;">
                            <h2 style="margin: 0 0 16px; font-size: 20px; font-weight: 700; color: #ffffff; line-height: 1.3;">
                                {{ $subjectLine }}
                            </h2>

                            <div style="font-size: 15px; line-height: 1.7; color: #cbd5e1; margin-bottom: 24px;">
                                {!! nl2br(e($messageContent)) !!}
                            </div>

                            <hr style="border: none; border-top: 1px solid #334155; margin: 28px 0 20px;">

                            <!-- Sender Signature -->
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td>
                                        <p style="margin: 0; font-size: 14px; font-weight: 600; color: #f8fafc;">
                                            {{ $organizerName }}
                                        </p>
                                        <p style="margin: 2px 0 0; font-size: 12px; color: #94a3b8;">
                                            {{ $organizationName ?: 'Event Organizer' }}
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="padding: 20px 32px; background-color: #0f172a; border-top: 1px solid #334155; text-align: center;">
                            <p style="margin: 0; font-size: 12px; color: #64748b;">
                                You are receiving this announcement because you are a registered participant of this event.
                            </p>
                            <p style="margin: 6px 0 0; font-size: 11px; color: #475569;">
                                &copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>

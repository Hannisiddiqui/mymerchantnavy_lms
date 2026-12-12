<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $mailSubject }}</title>
</head>
<body style="margin:0;background:#f5f7fb;font-family:Inter,'Segoe UI',Arial,sans-serif;color:#1e293b">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f7fb;padding:24px 12px">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#ffffff;border-radius:16px;border:1px solid #e5e9f0;overflow:hidden">
                    <!-- Brand Header -->
                    <tr>
                        <td style="padding:24px 30px 16px;background:#ffffff;border-bottom:1px solid #f1f5f9">
                            <a href="https://mymerchantnavy.com" target="_blank" style="display:inline-block;text-decoration:none">
                                <img src="https://mymerchantnavy.com/wp-content/uploads/2026/07/mmn-brand-logo-cropped.png" alt="My Merchant Navy" width="180" height="32" style="display:block;height:32px;width:180px;max-width:100%;border:0">
                            </a>
                        </td>
                    </tr>

                    <!-- Main Content -->
                    <tr>
                        <td style="padding:24px 30px 20px">
                            <h2 style="margin:0 0 10px;font-size:21px;font-weight:700;color:#0b1e3d">
                                {{ $renewed ? 'Course Access Renewed' : 'Welcome Aboard! Your Course is Ready' }}
                            </h2>
                            <p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#334155">
                                Hi <strong>{{ $student->name ?: ($student->nickname ?: 'Student') }}</strong>,
                            </p>
                            <p style="margin:0 0 18px;font-size:15px;line-height:1.6;color:#334155">
                                @if($renewed)
                                    Your access to <strong>{{ $course->title }}</strong> has been successfully renewed on your student dashboard.
                                @else
                                    You have been enrolled in <strong>{{ $course->title }}</strong>. Your learning materials are active and ready.
                                @endif
                            </p>

                            <!-- Course Summary Card -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;margin:18px 0">
                                <tr>
                                    <td style="padding:12px 18px;border-bottom:1px solid #edf2f7;font-size:13px;color:#64748b;width:30%">Course</td>
                                    <td style="padding:12px 18px;border-bottom:1px solid #edf2f7;font-size:14px;font-weight:700;color:#0f172a">{{ $course->title }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:12px 18px;border-bottom:1px solid #edf2f7;font-size:13px;color:#64748b">Validity</td>
                                    <td style="padding:12px 18px;border-bottom:1px solid #edf2f7;font-size:14px;font-weight:600;color:#0f172a">
                                        {{ $expiresAt ? 'Valid until ' . $expiresAt->format('d F Y') : 'Lifetime Access' }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:12px 18px;font-size:13px;color:#64748b">Status</td>
                                    <td style="padding:12px 18px;font-size:13px;font-weight:600;color:#16a34a">
                                        ● Active & Ready to Study
                                    </td>
                                </tr>
                            </table>

                            <!-- CTA Button -->
                            <div style="text-align:center;margin:22px 0 10px">
                                <a href="{{ $courseUrl }}" style="display:inline-block;background:#2563eb;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;padding:13px 32px;border-radius:10px;box-shadow:0 4px 6px -1px rgba(37, 99, 235, 0.2)">
                                    Start Learning Now →
                                </a>
                            </div>

                            @if($shouldIncludeGuide)
                                @include('emails.partials.lms-guide', [
                                    'studentEmail' => $student->email,
                                    'portalUrl' => $portalUrl,
                                    'courseTitle' => $course->title,
                                    'supportEmail' => $supportEmail,
                                    'supportWhatsapp' => $supportWhatsapp,
                                    'customNote' => $customNote,
                                ])
                            @endif

                            <div style="margin-top:28px;padding-top:18px;border-top:1px solid #f1f5f9;font-size:14px;color:#475569;line-height:1.5">
                                Best regards,<br>
                                <strong style="color:#0f172a">Team My Merchant Navy</strong>
                            </div>
                        </td>
                    </tr>
                </table>

                <!-- Footer -->
                <p style="margin:16px 0 0;font-size:12px;color:#94a3b8;text-align:center">
                    © {{ date('Y') }} My Merchant Navy • All rights reserved.<br>
                    India's Leading Merchant Navy Career Platform
                </p>
            </td>
        </tr>
    </table>
</body>
</html>

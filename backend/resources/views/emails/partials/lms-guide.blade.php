@php
    $studentEmail = $studentEmail ?? '';
    $courseTitle = $courseTitle ?? '';
    $customNote = $customNote ?? '';
    $supportEmail = $supportEmail ?? config('mail.support_email', 'support@mymerchantnavy.com');
    $portal = !empty($portalUrl) ? $portalUrl : 'https://lms.mymerchantnavy.com/login?ref=portal';
    $tutorialUrl = !empty($guideUrl) ? $guideUrl : (rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/') . '/guide');
@endphp

<!-- Clean Executive LMS Guide Card -->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px;border:1px solid #e2e8f0;border-radius:12px;background:#ffffff;overflow:hidden;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif">
    <!-- Header with Official Logo -->
    <tr>
        <td style="padding:18px 22px;background:#f8fafc;border-bottom:1px solid #e2e8f0">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                <tr>
                    <td valign="middle">
                        <a href="{{ $portal }}" target="_blank" style="display:inline-block;text-decoration:none">
                            <img src="https://mymerchantnavy.com/wp-content/uploads/2026/07/mmn-brand-logo-cropped.png" alt="My Merchant Navy" width="156" height="28" style="display:block;height:28px;width:156px;max-width:100%;border:0">
                        </a>
                    </td>
                    <td valign="middle" align="right">
                        <span style="display:inline-block;background:#0b1e3d;color:#ffffff;font-size:11px;font-weight:700;letter-spacing:0.5px;padding:4px 10px;border-radius:6px;text-transform:uppercase">
                            LMS Quick-Start
                        </span>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    <!-- Core Content Body -->
    <tr>
        <td style="padding:22px 22px 16px;background:#ffffff">
            <h4 style="margin:0 0 6px;font-size:16px;font-weight:800;color:#0b1e3d">
                How to Access & Navigate Your Student Portal
            </h4>
            <p style="margin:0 0 18px;font-size:13px;color:#64748b;line-height:1.5">
                Follow these 3 simple steps to log in, explore your curriculum, and start practicing:
            </p>

            <!-- 3 Clean Numbered Steps -->
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:16px">
                <!-- Step 1: Login -->
                <tr>
                    <td valign="top" style="width:28px;padding-right:12px;padding-bottom:14px">
                        <div style="width:24px;height:24px;line-height:24px;background:#0b1e3d;color:#ffffff;font-size:12px;font-weight:700;text-align:center;border-radius:6px">1</div>
                    </td>
                    <td valign="top" style="padding-bottom:14px">
                        <div style="font-size:13.5px;font-weight:700;color:#0f172a;margin-bottom:2px">
                            One-Click Login via Email OTP
                        </div>
                        <div style="font-size:12.5px;line-height:1.55;color:#475569">
                            Go to <strong style="color:#0f172a">lms.mymerchantnavy.com/login</strong> and enter your registered email{{ !empty($studentEmail) ? ' (' . $studentEmail . ')' : '' }}. Click <strong>&quot;Send OTP&quot;</strong> and enter the 6-digit code received in your inbox. No passwords required.
                        </div>
                    </td>
                </tr>

                <!-- Step 2: Courses & Folders -->
                <tr>
                    <td valign="top" style="width:28px;padding-right:12px;padding-bottom:14px">
                        <div style="width:24px;height:24px;line-height:24px;background:#0b1e3d;color:#ffffff;font-size:12px;font-weight:700;text-align:center;border-radius:6px">2</div>
                    </td>
                    <td valign="top" style="padding-bottom:14px">
                        <div style="font-size:13.5px;font-weight:700;color:#0f172a;margin-bottom:2px">
                            Access Course Syllabus &amp; Expand Folders
                        </div>
                        <div style="font-size:12.5px;line-height:1.55;color:#475569">
                            Click <strong>&quot;My Courses&quot;</strong> to view your enrolled curriculum{{ !empty($courseTitle) ? ' (' . $courseTitle . ')' : '' }}. Practice tests are organized in tidy folders (such as <em>Maths Mock Tests</em>) which start <strong>collapsed</strong> by default. Click any folder row to expand and view the tests inside.
                        </div>
                    </td>
                </tr>

                <!-- Step 3: Tests & Solutions -->
                <tr>
                    <td valign="top" style="width:28px;padding-right:12px;padding-bottom:10px">
                        <div style="width:24px;height:24px;line-height:24px;background:#0b1e3d;color:#ffffff;font-size:12px;font-weight:700;text-align:center;border-radius:6px">3</div>
                    </td>
                    <td valign="top" style="padding-bottom:10px">
                        <div style="font-size:13.5px;font-weight:700;color:#0f172a;margin-bottom:2px">
                            Attempt Mock Tests &amp; View Instant Solutions
                        </div>
                        <div style="font-size:12.5px;line-height:1.55;color:#475569">
                            Take real timed exams with IMU-CET clock simulation. Immediately after submitting, you get your score, percentile, and full verified step-by-step solutions for every question.
                        </div>
                    </td>
                </tr>
            </table>

            @if(!empty($customNote))
            <!-- Custom Note if provided -->
            <div style="background:#f8fafc;border-left:3px solid #0b1e3d;padding:10px 14px;border-radius:4px;font-size:12px;color:#334155;margin-bottom:16px;line-height:1.5">
                <strong>Academy Note:</strong> {!! nl2br(e($customNote)) !!}
            </div>
            @endif

            <!-- Clean Action Row -->
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding-top:14px;border-top:1px solid #f1f5f9">
                <tr>
                    <td valign="middle">
                        <a href="{{ $portal }}" style="display:inline-block;background:#0b1e3d;color:#ffffff;font-size:12.5px;font-weight:700;text-decoration:none;padding:10px 20px;border-radius:7px">
                            Launch Student Portal →
                        </a>
                    </td>
                    <td valign="middle" align="right">
                        <a href="{{ $tutorialUrl }}" style="display:inline-block;color:#2563eb;font-size:12px;font-weight:600;text-decoration:underline">
                            View Online Interactive Guide →
                        </a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    <!-- Footer Note -->
    <tr>
        <td style="padding:12px 22px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:11.5px;color:#64748b;line-height:1.5">
            Need assistance? While on the LMS, click the <strong>Support Assistant</strong> at the bottom right, or email us at <a href="mailto:{{ $supportEmail }}" style="color:#2563eb;text-decoration:none">{{ $supportEmail }}</a>.
        </td>
    </tr>
</table>

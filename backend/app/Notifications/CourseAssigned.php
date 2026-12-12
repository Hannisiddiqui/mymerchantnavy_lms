<?php

namespace App\Notifications;

use App\Models\Course;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/** A course was assigned, bought or renewed. In-app bell + email (when the student has an email). */
class CourseAssigned extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        private Course $course,
        private ?CarbonInterface $expiresAt = null,
        private bool $renewed = false,
        private bool $sendEmail = true,
        private ?bool $includeLmsGuide = null,
        private bool $isManualAssignment = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ($this->sendEmail && filled($notifiable->email)) ? ['database', 'mail'] : ['database'];
    }

    /** Shape matches `AppNotification` in student-app/src/types/index.ts */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'course_assigned',
            'title' => $this->renewed ? 'Course access renewed' : 'New course assigned',
            'body' => ($this->renewed ? "Your access to {$this->course->title} was renewed" : "You now have access to {$this->course->title}")
                .($this->expiresAt ? ' until '.$this->expiresAt->format('d M Y').'.' : '.'),
            'href' => "/my-courses/{$this->course->id}",
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $target = (string) Setting::get('lms_access_guide_target', 'all_students');
        $shouldIncludeGuide = match (true) {
            $this->includeLmsGuide !== null => (bool) $this->includeLmsGuide,
            $target === 'all_students' => true,
            $target === 'manual_only' => $this->isManualAssignment,
            default => false,
        };

        $portalUrl = (string) Setting::get('lms_access_guide_url', rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/').'/login?ref=portal');
        $courseUrl = rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/').'/my-courses/'.$this->course->id;
        $supportEmail = (string) Setting::get('support_email', 'support.mymerchantnavy@gmail.com');
        $supportWhatsapp = (string) Setting::get('support_whatsapp_number', '919911223344');
        $customNote = (string) Setting::get('lms_access_guide_custom_note', '');

        $subject = $this->renewed
            ? "Your access to {$this->course->title} was renewed"
            : "You now have access to {$this->course->title}";

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting('Hi '.($notifiable->nickname ?: ($notifiable->name ?: 'there')).',')
            ->line("Your course “{$this->course->title}” is ready on your dashboard.");

        if ($this->expiresAt) {
            $mail->line('Your access is valid until '.$this->expiresAt->format('d F Y').'.');
        }

        $mail->action('Start learning', $courseUrl);

        $mail->view('emails.course-assigned', [
            'mailSubject' => $subject,
            'student' => $notifiable,
            'course' => $this->course,
            'expiresAt' => $this->expiresAt,
            'renewed' => $this->renewed,
            'portalUrl' => $portalUrl,
            'courseUrl' => $courseUrl,
            'shouldIncludeGuide' => $shouldIncludeGuide,
            'supportEmail' => $supportEmail,
            'supportWhatsapp' => $supportWhatsapp,
            'customNote' => $customNote,
        ]);

        return $mail;
    }
}

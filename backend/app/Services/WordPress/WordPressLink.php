<?php

namespace App\Services\WordPress;

use App\Models\Course;
use App\Models\User;
use App\Models\Enrollment;
use App\Services\Courses\EnrollmentService;
use App\Services\Purchases\CouponService;
use App\Services\Purchases\PurchaseNotifier;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Everything about the link with the WordPress site: checking its signed messages, finding or creating the student,
 * giving the course that was bought, and the one-time "go to my course" sign-in token.
 */
class WordPressLink
{
    private const CLOCK_SKEW = 300;

    public function __construct(
        private EnrollmentService $enrollments,
        private PurchaseNotifier $notifier,
        private CouponService $coupons,
    ) {}

    /**
     * The shared secret. A secret made on Super Admin > WordPress link (stored encrypted) wins; otherwise LMS_WP_SECRET from .env.
     * WordPress must hold the very same text (WordPress > Settings > LMS link > Shared secret).
     */
    public static function secret(): string
    {
        $stored = Setting::get('wordpress_secret');
        if ($stored) {
            try {
                return Crypt::decryptString($stored);
            } catch (\Throwable) {
                // an unreadable value (APP_KEY changed) falls back to .env
            }
        }

        return (string) config('lms.wordpress.secret');
    }

    public static function secretIsStrong(): bool
    {
        return strlen(self::secret()) >= 32;
    }

    public function enabled(): bool
    {
        return filled(self::secret());
    }

    // ------------------------------------------------------------ signed messages

    /** Header X-MMN-Signature = hex hmac-sha256 of "{X-MMN-Timestamp}.{raw body}". */
    public function validRequest(string $timestamp, string $signature, string $body): bool
    {
        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::CLOCK_SKEW) {
            return false;
        }

        return hash_equals($this->mac("{$timestamp}.{$body}"), strtolower($signature));
    }

    private function mac(string $data): string
    {
        return hash_hmac('sha256', $data, self::secret());
    }

    // ------------------------------------------------------------ students and courses

    /** The student with this email; created (without any course) when new. Name and phone only fill empty fields. */
    public function student(string $email, ?string $name = null, ?string $phone = null, ?int $wpUserId = null, bool $verified = false): User
    {
        $email = mb_strtolower(trim($email));
        $user = User::whereRaw('lower(email) = ?', [$email])->first() ?? new User(['email' => $email]);
        $digits = $this->phone($phone);
        // Phone numbers are unique: one that another account holds must never stop a paid student getting an account.
        $holder = ! $user->phone && $digits ? User::where('phone', 'like', "%{$digits}")->whereKeyNot($user->id ?? 0)->first() : null;
        // An empty phone-only record (made when the number was verified on the website) becomes this student's account.
        if ($holder && ! $user->exists && blank($holder->email) && $holder->enrollments()->doesntExist() && $holder->attempts()->doesntExist()) {
            $user = $holder->fill(['email' => $email, 'name' => null, 'nickname' => null]);
        }

        if (blank($user->name)) {
            if (filled($name)) {
                $user->name = mb_substr(trim($name), 0, 120);
            } else {
                $prefix = explode('@', $email)[0];
                $cleanName = ucwords(str_replace(['.', '_', '-'], ' ', preg_replace('/[0-9]+$/', '', $prefix)));
                $user->name = filled($cleanName) ? $cleanName : $prefix;
            }
        }
        $user->phone = $user->phone ?: ($holder ? null : $digits);
        $user->wordpress_user_id = $user->wordpress_user_id ?: $wpUserId;
        // WordPress emailed a code to this address and the student typed it back: the address is proven.
        $user->email_verified_at = $user->email_verified_at ?: ($verified ? now() : null);
        // A student who came from WordPress already gave their name there: no profile form on their first visit.
        // (Target exam and attempt year stay empty; they can add them under My Profile.)
        if (! $user->profile_completed_at && filled($name)) {
            $user->nickname = $user->nickname ?: explode(' ', trim($user->name))[0];
            $user->profile_completed_at = now();
        }
        $user->save();

        return $user;
    }

    /** @return array{exists: bool, matched_by: ?string, name: ?string, email: ?string, phone: ?string, already_purchased: bool} */
    public function check(string $email, ?string $productId = null, ?string $phone = null): array
    {
        $email = mb_strtolower(trim($email));
        $cleanPhone = substr(preg_replace('/\D+/', '', (string) $phone), -10);

        // Match user by email or 10-digit mobile number
        $user = User::whereRaw('lower(email) = ?', [$email])
            ->when($cleanPhone && strlen($cleanPhone) === 10, function ($q) use ($cleanPhone) {
                $q->orWhere('phone', $cleanPhone)
                    ->orWhere('phone', '+91'.$cleanPhone)
                    ->orWhere('phone', 'like', "%{$cleanPhone}");
            })
            ->first();

        $matchedBy = null;
        if ($user) {
            $emailMatches = mb_strtolower((string) $user->email) === $email;
            $userDigits = substr(preg_replace('/\D+/', '', (string) $user->phone), -10);
            $phoneMatches = $cleanPhone && strlen($cleanPhone) === 10 && ($userDigits === $cleanPhone);

            if ($emailMatches && $phoneMatches) {
                $matchedBy = 'both';
            } elseif ($emailMatches) {
                $matchedBy = 'email';
            } elseif ($phoneMatches) {
                $matchedBy = 'phone';
            } else {
                $matchedBy = 'account';
            }
        }

        $alreadyPurchased = false;
        if ($user && $productId) {
            $courses = $this->coursesFor($productId);
            if (! empty($courses)) {
                $courseIds = array_map(fn ($c) => $c->id, $courses);
                $alreadyPurchased = $user->enrollments()
                    ->whereIn('course_id', $courseIds)
                    ->where('status', 'active')
                    ->where(function ($q) {
                        $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->exists();
            }
        }

        return [
            'exists' => $user !== null,
            'matched_by' => $matchedBy,
            'name' => $user?->name,
            'email' => $user?->email,
            'phone' => $user?->phone,
            'already_purchased' => $alreadyPurchased,
        ];
    }

    /** @return array<int,Course> courses sold under this WordPress product id */
    public function coursesFor(string $productId): array
    {
        $productId = trim($productId);

        return Course::whereNotNull('wordpress_product_id')->get()
            ->filter(fn (Course $c) => in_array($productId, array_map('trim', explode(',', $c->wordpress_product_id)), true))
            ->values()->all();
    }

    /**
     * Gives the courses of a product after a payment and sends the two purchase e-mails (student + admin) once.
     *
     * @return array<int,string> titles of the courses newly given
     */
    public function enroll(
        User $student,
        string $productId,
        ?string $orderId = null,
        ?string $paymentId = null,
        ?float $amount = null,
        ?\DateTimeInterface $purchaseDate = null,
        ?string $couponCode = null,
        ?float $discountAmount = null,
    ): array {
        $given = [];
        $givenIds = [];
        // A price of 0 is a free sign-up. When WordPress sends no amount (older plugin), it is treated as a paid purchase.
        $purchaseType = ($amount !== null && $amount <= 0) ? 'free' : 'paid';
        foreach ($this->coursesFor($productId) as $course) {
            if ($this->enrollments->assign(
                student: $student,
                course: $course,
                by: null,
                purchaseDate: $purchaseDate ?: now(),
                purchaseType: $purchaseType,
                orderId: $orderId,
                paymentId: $paymentId,
                amount: $amount,
                couponCode: $couponCode,
                discountAmount: $discountAmount,
                sendCourseEmail: false, // the purchase e-mail below replaces the plain "course assigned" e-mail
            )) {
                $given[] = $course->title;
                $givenIds[] = $course->id;
            }
        }

        // Only on a real change: a repeated message for the same order gives nothing, so nobody gets a second e-mail.
        if ($givenIds) {
            $this->coupons->markUsed($couponCode);
            $this->notifier->send(
                $student,
                Enrollment::where('user_id', $student->id)->whereIn('course_id', $givenIds)->with('course')->get()
            );

            // Auto-fill student's target exam based on the purchased course/pass if not already set
            if (blank($student->getRawOriginal('target_exam')) && ! empty($given)) {
                foreach ($given as $courseTitle) {
                    $inferred = self::inferTargetExam($courseTitle);
                    if ($inferred) {
                        $student->target_exam = $inferred;
                        $student->save();
                        break;
                    }
                }
            }
        }

        return $given;
    }

    /** Infers standard Target Exam option based on course title or pass purchased. */
    public static function inferTargetExam(string $courseTitle): ?string
    {
        $title = mb_strtolower($courseTitle);
        if (str_contains($title, 'gp') || str_contains($title, 'g.p') || str_contains($title, 'general purpose')) {
            return 'GP Rating';
        }
        if (str_contains($title, 'dns') || str_contains($title, 'bsc') || str_contains($title, 'b.sc') || str_contains($title, 'nautical')) {
            return 'DNS (Diploma in Nautical Science)';
        }
        if (str_contains($title, 'b.tech') || str_contains($title, 'btech') || str_contains($title, 'marine engineering')) {
            return 'B.Tech Marine Engineering';
        }
        if (str_contains($title, 'eto') || str_contains($title, 'electro')) {
            return 'ETO (Electro-Technical Officer)';
        }
        if (str_contains($title, 'sponsorship') || str_contains($title, 'company')) {
            return 'Company Sponsorship Exam';
        }
        if (str_contains($title, 'imu') || str_contains($title, 'cet') || str_contains($title, 'foundation')) {
            return 'IMU-CET';
        }

        return null;
    }

    /** What WordPress should charge: it sends the price, the LMS returns the discount of the coupon (if any). */
    public function quote(string $productId, float $price, ?string $coupon, ?string $email): array
    {
        return $this->coupons->quote($productId, $price, $coupon, $email);
    }

    private function phone(?string $phone): ?string
    {
        $digits = substr(preg_replace('/\D+/', '', (string) $phone), -10);

        return strlen($digits) === 10 ? $digits : null;
    }

    // ------------------------------------------------------------ one-time sign-in token

    /** Token as WordPress builds it: base64url(json{e,x,j,v}) . "." . hex hmac. v = WordPress has verified this email. */
    public function makeToken(string $email, ?int $expires = null, bool $verified = false, ?string $go = null): string
    {
        $json = json_encode(['e' => mb_strtolower($email), 'x' => $expires ?? time() + 120, 'j' => bin2hex(random_bytes(8)), 'v' => $verified, 'g' => $go]);
        $payload = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');

        return $payload.'.'.$this->mac($payload);
    }

    /** @return array{email: string, verified: bool, go: ?string}|null null when the token is forged, expired or already used */
    public function claimsFromToken(string $token): ?array
    {
        [$payload, $sig] = array_pad(explode('.', $token, 2), 2, '');
        if ($payload === '' || ! hash_equals($this->mac($payload), strtolower($sig))) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        $latest = time() + config('lms.wordpress.sso_minutes') * 60 + self::CLOCK_SKEW;
        if (! is_array($data) || ! isset($data['e'], $data['x'], $data['j']) || $data['x'] < time() || $data['x'] > $latest) {
            return null;
        }
        // usable once
        if (! Cache::add('wp-sso:'.$data['j'], 1, now()->addMinutes(config('lms.wordpress.sso_minutes') + 10))) {
            return null;
        }

        $email = filter_var($data['e'], FILTER_VALIDATE_EMAIL);

        // where to send the student inside the student site: only a plain path such as /my-courses/3, never another site
        $go = $data['g'] ?? null;
        $go = is_string($go) && preg_match('#^/[A-Za-z0-9_/-]{0,100}$#', $go) && ! str_contains($go, '//') ? $go : null;

        return $email ? [
            'email' => $email,
            'name' => isset($data['n']) && is_string($data['n']) ? trim($data['n']) : null,
            'phone' => isset($data['p']) && is_string($data['p']) ? trim($data['p']) : null,
            'verified' => ($data['v'] ?? false) === true,
            'go' => $go,
        ] : null;
    }
}

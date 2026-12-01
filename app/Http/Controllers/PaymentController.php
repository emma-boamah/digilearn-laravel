<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PricingPlan;
use App\Models\UserSubscription;
use App\Notifications\PaymentSuccessfulNotification;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    protected PaystackService $paystack;

    public function __construct(PaystackService $paystack)
    {
        $this->paystack = $paystack;
    }

    /**
     * Initiate payment for a pricing plan
     */
    public function initiatePayment(Request $request)
    {
        $request->validate([
            'plan_id' => 'required|exists:pricing_plans,slug',
            'duration' => 'required|in:month,3month,6month,12month,trial,term',
        ]);

        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }

        // Block checkout if subscriptions are disabled
        if (!\App\Models\PlatformSetting::isSubscriptionEnabled()) {
            return redirect()->route('dashboard.digilearn')
                ->with('info', 'All learning content is currently free! No subscription or payment is required.');
        }

        // Check if user is suspended
        if ($user->isSuspended()) {
            return redirect()->route('auth.suspended');
        }

        $plan = PricingPlan::where('slug', $request->plan_id)->firstOrFail();

        // Calculate amount based on duration
        $amount = $this->calculateAmount($plan, $request->duration);

        // Check if user already had a trial
        if ($request->duration === 'trial') {
            $hasHadTrial = UserSubscription::where('user_id', $user->id)
                ->whereNotNull('trial_ends_at')
                ->exists();

            if ($hasHadTrial) {
                return back()->with('error', 'You have already used your trial period. Please choose a paid plan.');
            }
        }

        if ($amount == 0 && $request->duration !== 'trial') {
            return back()->withErrors(['error' => 'Invalid payment amount']);
        }

        // Generate unique reference
        $reference = 'PAY-' . Str::uuid();

        // Create payment record
        $payment = Payment::create([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'amount' => $amount,
            'currency' => $plan->currency,
            'reference' => $reference,
            'status' => 'pending',
            'metadata' => [
                'duration' => $request->duration,
                'plan_name' => $plan->name,
            ],
        ]);

        // If trial, handle directly
        if ($request->duration === 'trial') {
            return $this->handleTrialPayment($payment);
        }

        // Initialize Paystack payment
        try {
            $paystackResponse = $this->paystack->initializePayment([
                'email' => $user->email,
                'amount' => $amount * 100, // Convert to kobo
                'reference' => $reference,
                'callback_url' => route('payment.callback'),
                'metadata' => [
                    'payment_id' => $payment->id,
                    'user_id' => $user->id,
                    'plan_id' => $plan->id,
                    'duration' => $request->duration,
                ],
            ]);

            return response()->json([
                'success' => true,
                'authorization_url' => $paystackResponse['data']['authorization_url'],
                'reference' => $reference,
            ]);
        } catch (\Exception $e) {
            Log::error('Paystack payment initialization failed', [
                'error' => $e->getMessage(),
                'payment_id' => $payment->id,
            ]);

            $payment->update(['status' => 'failed']);
            return response()->json([
                'success' => false,
                'message' => 'Payment initialization failed. Please try again.',
            ], 500);
        }
    }

    /**
     * Initiate payment for B2B Schools (Dynamic Seat-based Pricing)
     */
    public function initiateB2bPayment(Request $request)
    {
        $user = Auth::user();
        $school = $user->school;

        if (!$school) {
            return response()->json(['success' => false, 'message' => 'No school associated with this account.'], 403);
        }

        $usedSeats = max(1, $school->usedSeats()); // Bill at least 1 seat or minimum seats
        // If they are checking out for the first time, maybe we bill a minimum of 10 seats?
        // Actually, let's bill the usedSeats. If 0, bill for 1.
        $amount = $usedSeats * $school->price_per_seat;
        $currency = 'GHS'; // Assuming GHS for now
        $duration = $school->billing_cycle === 'annual' ? '12month' : 'term';

        if ($amount <= 0) {
            return response()->json(['success' => false, 'message' => 'Invalid payment amount.'], 400);
        }

        $reference = 'PAY-B2B-' . Str::uuid();

        $payment = Payment::create([
            'user_id' => $user->id,
            'pricing_plan_id' => $school->pricing_plan_id ?? PricingPlan::where('slug', 'school-pro')->first()?->id,
            'amount' => $amount,
            'currency' => $currency,
            'reference' => $reference,
            'status' => 'pending',
            'metadata' => [
                'duration' => $duration,
                'plan_name' => ucfirst($school->plan_tier) . ' Plan',
                'is_b2b' => true,
                'seats' => $usedSeats
            ],
        ]);

        try {
            $paystackResponse = $this->paystack->initializePayment([
                'email' => $user->email,
                'amount' => $amount * 100, // Convert to kobo
                'reference' => $reference,
                'callback_url' => route('payment.callback'),
                'metadata' => [
                    'payment_id' => $payment->id,
                    'user_id' => $user->id,
                    'is_b2b' => true,
                ],
            ]);

            return response()->json([
                'success' => true,
                'authorization_url' => $paystackResponse['data']['authorization_url'],
                'reference' => $reference,
            ]);
        } catch (\Exception $e) {
            Log::error('B2B Paystack payment initialization failed', [
                'error' => $e->getMessage(),
                'payment_id' => $payment->id,
            ]);

            $payment->update(['status' => 'failed']);
            return response()->json(['success' => false, 'message' => 'Payment initialization failed.'], 500);
        }
    }

    /**
     * Handle Paystack callback
     */
    public function callback(Request $request)
    {
        $reference = $request->query('reference');

        if (!$reference) {
            return redirect()->route('pricing')->withErrors(['error' => 'Invalid payment reference']);
        }

        try {
            $paystackResponse = $this->paystack->verifyPayment($reference);

            $payment = Payment::where('reference', $reference)->first();

            if (!$payment) {
                Log::error('Payment not found for reference', ['reference' => $reference]);
                return redirect()->route('pricing')->withErrors(['error' => 'Payment record not found']);
            }

            if ($paystackResponse['data']['status'] === 'success') {
                $this->handleSuccessfulPayment($payment, $paystackResponse['data']);
                if (Auth::check()) {
                    $isWalletTopup = ($payment->fresh()->metadata['type'] ?? null) === 'credit_topup';
                    return redirect()->route('payment.success')
                        ->with('topup_success', $isWalletTopup)
                        ->with('topup_amount', $isWalletTopup ? $payment->amount : null);
                } else {
                    return redirect()->route('login')->with('success', 'Payment successful! Please login to access your account.');
                }
            } else {
                $payment->update(['status' => 'failed']);
                if (Auth::check()) {
                    return redirect()->route('payment.cancel')->withErrors(['error' => 'Payment was not successful']);
                } else {
                    return redirect()->route('pricing')->withErrors(['error' => 'Payment was not successful. Please try again.']);
                }
            }
        } catch (\Exception $e) {
            Log::error('Payment verification failed', [
                'reference' => $reference,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('pricing')->withErrors(['error' => 'Payment verification failed']);
        }
    }

    /**
     * Handle Paystack webhook
     */
    public function webhook(Request $request)
    {
        $signature = $request->header('x-paystack-signature');

        if (!$signature) {
            return response()->json(['error' => 'No signature'], 401);
        }

        $secret = config('services.paystack.secret');
        $computedSignature = hash_hmac('sha512', $request->getContent(), $secret);

        if ($signature !== $computedSignature) {
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $payload = json_decode($request->getContent(), true);

        if ($payload['event'] === 'charge.success') {
            $reference = $payload['data']['reference'];
            $payment = Payment::where('reference', $reference)->first();

            if ($payment && $payment->status !== 'success') {
                $this->handleSuccessfulPayment($payment, $payload['data']);
            }
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * Payment success page
     */
    public function success()
    {
        return view('payment.success');
    }

    /**
     * Payment cancel page
     */
    public function cancel()
    {
        return view('payment.cancel');
    }

    /**
     * Calculate payment amount based on plan and duration
     */
    private function calculateAmount(PricingPlan $plan, string $duration): float
    {
        return $plan->getPriceForDuration($duration);
    }


    /**
     * Handle trial payment
     */
    private function handleTrialPayment(Payment $payment)
    {
        $payment->update([
            'status' => 'success',
            'paid_at' => now(),
        ]);

        $this->createOrUpdateSubscription($payment, 'trial');

        return redirect()->route('payment.success');
    }

    /**
     * Manually / Programmatically verify and sync a payment status with Paystack
     */
    public function verifyAndSyncPayment(Payment $payment): array
    {
        if ($payment->status === 'success') {
            return [
                'success' => true,
                'status' => 'already_success',
                'message' => 'Payment is already marked as successful.',
            ];
        }

        try {
            $paystackResponse = $this->paystack->verifyPayment($payment->reference);

            if (($paystackResponse['data']['status'] ?? null) === 'success') {
                $meta = $payment->metadata ?? [];
                $meta['verified_via_sync'] = true;
                $meta['sync_verified_at'] = now()->toISOString();
                $meta['gateway_response'] = $paystackResponse['data']['gateway_response'] ?? 'Successful';
                $meta['channel'] = $paystackResponse['data']['channel'] ?? null;
                $payment->metadata = $meta;
                $payment->save();

                $this->handleSuccessfulPayment($payment, $paystackResponse['data']);

                return [
                    'success' => true,
                    'status' => 'success',
                    'message' => 'Payment successfully verified and subscription activated.',
                    'data' => $paystackResponse['data'],
                ];
            } else {
                $status = $paystackResponse['data']['status'] ?? 'unknown';
                $meta = $payment->metadata ?? [];
                $meta['gateway_response'] = $paystackResponse['data']['gateway_response'] ?? ucfirst($status);
                $meta['channel'] = $paystackResponse['data']['channel'] ?? null;
                $meta['last_sync_checked_at'] = now()->toISOString();
                $payment->metadata = $meta;
                if (in_array($status, ['failed', 'abandoned'])) {
                    $payment->status = 'failed';
                }
                $payment->save();

                return [
                    'success' => false,
                    'status' => $status,
                    'message' => "Payment status on Paystack is '{$status}'. " . ($paystackResponse['data']['gateway_response'] ?? ''),
                ];
            }
        } catch (\Exception $e) {
            Log::error('Payment sync verification failed', [
                'payment_id' => $payment->id,
                'reference' => $payment->reference,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'status' => 'error',
                'message' => 'Failed to communicate with Paystack: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Handle successful payment
     */
    public function handleSuccessfulPayment(Payment $payment, array $paystackData)
    {
        // Validate that the paid amount matches the expected amount
        $paidAmount = $paystackData['amount'] / 100; // Convert from kobo to GHS
        
        // Cast both to float for comparison with tolerance for floating point errors
        $expectedAmount = (float) $payment->amount;
        $paidAmountFloat = (float) $paidAmount;

        if (!$this->amountsMatch($expectedAmount, $paidAmountFloat)) {
            Log::error('Payment amount mismatch', [
                'payment_id' => $payment->id,
                'reference' => $payment->reference,
                'expected_amount' => $expectedAmount,
                'paid_amount' => $paidAmountFloat,
            ]);

            $meta = $payment->metadata ?? [];
            $meta['gateway_response'] = 'Amount mismatch error: Expected GH₵' . $expectedAmount . ', Paid GH₵' . $paidAmountFloat;
            $payment->update([
                'status' => 'failed',
                'metadata' => $meta,
            ]);
            return;
        }

        $meta = $payment->metadata ?? [];
        $meta['gateway_response'] = $paystackData['gateway_response'] ?? 'Successful';
        $meta['channel'] = $paystackData['channel'] ?? null;
        if (!empty($paystackData['customer']['phone'])) {
            $meta['customer_phone'] = $paystackData['customer']['phone'];
        }

        $payment->update([
            'status' => 'success',
            'transaction_id' => $paystackData['id'],
            'payment_provider' => $this->extractPaymentProvider($paystackData),
            'paid_at' => now(),
            'metadata' => $meta,
        ]);

        // Credit wallet top-up: add credits and return early
        if (($payment->metadata['type'] ?? null) === 'credit_topup') {
            $payment->user->increment('credit_balance', $payment->amount);

            $payment->user->notify(new PaymentSuccessfulNotification([
                'amount'         => $payment->amount,
                'currency'       => $payment->currency,
                'transaction_id' => $payment->transaction_id,
                'reference'      => $payment->reference,
                'plan_name'      => 'Credit Wallet Top-Up',
            ]));

            return;
        }

        $this->createOrUpdateSubscription($payment, 'active');

        // Send notification
        $payment->user->notify(new PaymentSuccessfulNotification([
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'transaction_id' => $payment->transaction_id,
            'reference' => $payment->reference,
            'plan_name' => $payment->pricingPlan->name ?? 'Unknown Plan',
        ]));

        // If the user belongs to a pending school, activate it and set subscription dates
        if ($payment->user->school) {
            $school = $payment->user->school;
            $duration = $payment->metadata['duration'] ?? 'term';

            // Calculate subscription period
            $subscriptionMonths = match($duration) {
                'term' => 4,      // ~1 school term
                'annual', '12month' => 12,
                '6month' => 6,
                '3month' => 3,
                'month' => 1,
                default => 4,
            };

            $updates = [
                'subscription_starts_at' => now(),
                'subscription_expires_at' => now()->addMonths($subscriptionMonths),
                'grace_period_ends_at' => now()->addMonths($subscriptionMonths)->addDays(14),
            ];

            if ($school->status === 'pending') {
                $updates['status'] = 'active';
            }

            $school->update($updates);
        }
    }

    /**
     * Extract payment provider from Paystack data
     */
    private function extractPaymentProvider(array $paystackData): ?string
    {
        // Paystack provides channel info
        $channel = $paystackData['channel'] ?? null;

        return match ($channel) {
            'mobile_money' => $this->extractMobileMoneyProvider($paystackData),
            default => $channel,
        };
    }

    /**
     * Extract mobile money provider
     */
    private function extractMobileMoneyProvider(array $paystackData): ?string
    {
        // Check authorization data for provider info
        $authorization = $paystackData['authorization'] ?? [];

        if (isset($authorization['mobile_money_provider'])) {
            return $authorization['mobile_money_provider'];
        }

        // Fallback to checking bank name or other fields
        return $authorization['bank'] ?? 'Mobile Money';
    }

    /**
     * Create or update user subscription
     */
    private function createOrUpdateSubscription(Payment $payment, string $status)
    {
        $duration = $payment->metadata['duration'] ?? 'month';
        
        // Deactivate all existing active subscriptions for this user EXCEPT the one they are renewing
        UserSubscription::where('user_id', $payment->user_id)
            ->where('pricing_plan_id', '!=', $payment->pricing_plan_id)
            ->whereIn('status', ['active', 'trial', 'grace_period'])
            ->update(['status' => 'cancelled', 'metadata' => \DB::raw("JSON_SET(IFNULL(metadata, '{}'), '$.cancelled_reason', 'Upgraded/Switched Plan')")]);

        $existingSub = UserSubscription::where('user_id', $payment->user_id)
            ->where('pricing_plan_id', $payment->pricing_plan_id)
            ->first();

        $baseDate = now();
        // If renewing the exact same active plan early, append to the existing expiry date instead of resetting
        if ($existingSub && $existingSub->status === 'active' && $existingSub->expires_at && $existingSub->expires_at->isFuture()) {
            $baseDate = $existingSub->expires_at;
        }

        $expiresAt = $this->calculateExpiryDateFromBase($duration, $baseDate);

        UserSubscription::updateOrCreate(
            ['user_id' => $payment->user_id, 'pricing_plan_id' => $payment->pricing_plan_id],
            [
                'status' => $status,
                // Only update started_at if it's a completely new/expired subscription
                'started_at' => ($existingSub && $existingSub->status === 'active' && $existingSub->expires_at && $existingSub->expires_at->isFuture()) ? $existingSub->started_at : now(),
                'expires_at' => $expiresAt,
                'trial_ends_at' => $status === 'trial' ? $expiresAt : null,
                'amount_paid' => $payment->amount,
                'payment_method' => 'paystack',
                'transaction_id' => $payment->transaction_id,
                'metadata' => [
                    'payment_id' => $payment->id,
                    'reference' => $payment->reference,
                    'duration' => $duration,
                ],
            ]
        );
    }

    /**
     * Compare two amounts with tolerance for floating point precision
     * Allows for up to 0.01 difference (1 pesewa)
     */
    private function amountsMatch(float $expected, float $paid): bool
    {
        $tolerance = 0.05; // 5 pesewas tolerance for floating point / rounding
        return abs($expected - $paid) <= $tolerance;
    }

    /**
     * Calculate subscription expiry date
     */
    private function calculateExpiryDateFromBase(string $duration, \Carbon\Carbon $baseDate): ?\Carbon\Carbon
    {
        $daysInMonth = 30; // Standardize to 30 days or use $baseDate->copy()->addMonths(1)
        
        $date = $baseDate->copy();

        return match ($duration) {
            'trial' => $date->addDays(7),
            'month' => $date->addMonthsNoOverflow(1),
            '3month' => $date->addMonthsNoOverflow(3),
            '6month' => $date->addMonthsNoOverflow(6),
            '12month' => $date->addMonthsNoOverflow(12),
            default => null,
        };
    }

    private function calculateExpiryDate(string $duration): ?\Carbon\Carbon
    {
        return $this->calculateExpiryDateFromBase($duration, now());
    }
}

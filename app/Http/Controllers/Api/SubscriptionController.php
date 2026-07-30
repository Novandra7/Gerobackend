<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponseTrait;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserAddress;
use App\Http\Resources\SubscriptionResource;
use App\Http\Resources\SubscriptionPlanResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Phiki\Support\Str;

class SubscriptionController extends Controller
{
    use ApiResponseTrait;

    public function index(Request $request)
    {
        $user = User::findOrFail(Auth::id());

        $query = Subscription::with(['subscriptionPlan', 'address'])
            ->where('user_id', $user->id);

        // Filter by address_id if provided
        if ($request->has('address_id')) {
            $address = $user->addresses()->findOrFail($request->address_id);
            $query->where('address_id', $address->id);
        }

        $subscriptions = $query->latest()->paginate(20);

        return $this->successResponse([
            'subscriptions' => SubscriptionResource::collection($subscriptions->items()),
            'pagination' => [
                'current_page' => $subscriptions->currentPage(),
                'last_page' => $subscriptions->lastPage(),
                'per_page' => $subscriptions->perPage(),
                'total' => $subscriptions->total(),
            ]
        ]);
    }

    public function show(int $id)
    {
        $user = User::findOrFail(Auth::id());

        $subscription = Subscription::with(['subscriptionPlan', 'address'])
            ->where('user_id', $user->id)
            ->findOrFail($id);

        return $this->successResponse(
            new SubscriptionResource($subscription)
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'address_id' => 'required|integer|exists:user_addresses,id',
            'subscription_plan_id' => 'required|exists:subscription_plans,id',
            'payment_method' => 'string|max:100',
            'auto_renew' => 'boolean',
        ]);

        $user = User::findOrFail(Auth::id());

        // Validate address belongs to user
        $address = $user->addresses()->findOrFail($data['address_id']);

        $plan = SubscriptionPlan::findOrFail($data['subscription_plan_id']);

        // Check if this address already has an active subscription
        $activeSubscription = Subscription::where('address_id', $address->id)
            ->where('status', 'active')
            ->where('end_date', '>', now())
            ->first();

        if ($activeSubscription) {
            return $this->errorResponse('This address already has an active subscription', 422);
        }

        try {
            DB::beginTransaction();

            // Calculate subscription period
            $startDate = now();
            $endDate = match ($plan->billing_cycle) {
                'monthly' => $startDate->copy()->addMonth(),
                'yearly' => $startDate->copy()->addYear(),
                default => $startDate->copy()->addMonth(),
            };

            $subscription = Subscription::create([
                'user_id' => $user->id,
                'address_id' => $address->id,
                'subscription_plan_id' => $plan->id,
                'status' => 'pending',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'auto_renew' => $data['auto_renew'] ?? false,
                'payment_method' => $data['payment_method'] ?? null,
                'amount_paid' => $plan->price,
                'payment_reference' => null,
            ]);

            // Sync subscription status to the address
            $address->update([
                'subscription_status' => 'pending',
                'subscription_start_date' => $startDate,
                'subscription_end_date' => $endDate,
            ]);

            DB::commit();

            return $this->successResponse(
                new SubscriptionResource($subscription->load(['subscriptionPlan', 'address'])),
                'Subscription created successfully',
                201
            );
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->errorResponse('Failed to create subscription: ' . $e->getMessage(), 500);
        }
    }

    public function activate(Request $request, string $id)
    {
        $data = $request->validate([
            'payment_method' => 'required|string|max:100',
        ]);

        $user = User::findOrFail(Auth::id());

        $subscription = Subscription::where('user_id', $user->id)
            ->findOrFail($id);

        if ($subscription->status !== 'pending') {
            return $this->errorResponse('Subscription cannot be activated', 422);
        }

        $startDate = now();
        $plan = $subscription->subscriptionPlan;
        $endDate = match ($plan->billing_cycle) {
            'monthly' => $startDate->copy()->addMonth(),
            'yearly' => $startDate->copy()->addYear(),
            default => $startDate->copy()->addMonth(),
        };

        $subscription->update([
            'status' => 'active',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'payment_method' => $data['payment_method'],
        ]);

        // Sync subscription status to the address
        if ($subscription->address_id) {
            UserAddress::where('id', $subscription->address_id)->update([
                'subscription_status' => 'active',
                'subscription_start_date' => $startDate,
                'subscription_end_date' => $endDate,
            ]);
        }

        return $this->successResponse(
            new SubscriptionResource($subscription->load(['subscriptionPlan', 'address'])),
            'Subscription activated successfully'
        );
    }

    public function cancel(Request $request, string $id)
    {
        $user = User::findOrFail(Auth::id());

        $subscription = Subscription::where('user_id', $user->id)
            ->findOrFail($id);

        if (!in_array($subscription->status, ['active', 'pending'])) {
            return $this->errorResponse('Subscription cannot be cancelled', 422);
        }

        $data = $request->validate([
            'cancellation_reason' => 'nullable|string|max:500',
        ]);

        $subscription->update([
            'status' => 'cancelled',
            'auto_renew' => false,
            'cancelled_at' => now(),
            'cancellation_reason' => $data['cancellation_reason'] ?? null,
        ]);

        // Sync subscription status to the address
        if ($subscription->address_id) {
            UserAddress::where('id', $subscription->address_id)->update([
                'subscription_status' => 'cancelled',
            ]);
        }

        return $this->successResponse(
            new SubscriptionResource($subscription->load(['subscriptionPlan', 'address'])),
            'Subscription cancelled successfully'
        );
    }

    public function getCurrentSubscription(Request $request)
    {
        $user = User::findOrFail(Auth::id());

        $query = Subscription::with(['subscriptionPlan', 'address'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('end_date', '>', now());

        if ($request->has('address_id')) {
            $address = $user->addresses()->findOrFail($request->address_id);
            $query->where('address_id', $address->id);
        } else {
            // Default: get subscription for default address
            $defaultAddress = $user->defaultAddress;
            if ($defaultAddress) {
                $query->where('address_id', $defaultAddress->id);
            }
        }

        $subscription = $query->first();

        if (!$subscription) {
            return $this->successResponse(null, 'No active subscription found');
        }

        return $this->successResponse(
            new SubscriptionResource($subscription)
        );
    }

    public function update(Request $request, string $id)
    {
        $data = $request->validate([
            'subscription_plan_id' => 'sometimes|exists:subscription_plans,id',
            'auto_renew'           => 'sometimes|boolean',
            'payment_method'       => 'sometimes|max:100',
        ]);

        $user = User::findOrFail(Auth::id());

        $subscription = Subscription::where('user_id', $user->id)
            ->findOrFail($id);

        try {
            DB::beginTransaction();

            // When changing plan, only allow if subscription is still pending
            if (isset($data['subscription_plan_id'])) {
                if ($subscription->status !== 'pending') {
                    return $this->errorResponse('Plan can only be changed while subscription is pending', 422);
                }
                $plan = SubscriptionPlan::findOrFail($data['subscription_plan_id']);
                $data['amount_paid'] = $plan->price;
            }

            $subscription->update($data);

            DB::commit();

            return $this->successResponse(
                new SubscriptionResource($subscription->load(['subscriptionPlan', 'address'])),
                'Subscription updated successfully'
            );
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->errorResponse('Failed to update subscription: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Delete subscription (admin or owner only)
     * Note: Active subscriptions should be cancelled first before deletion
     */
    public function destroy(string $id)
    {
        $user = User::findOrFail(Auth::id());

        // Admin can delete any subscription
        if ($user->role === 'admin') {
            $subscription = Subscription::findOrFail($id);
        } else {
            // Regular users can only delete their own subscriptions
            $subscription = Subscription::where('user_id', $user->id)
                ->findOrFail($id);
        }

        // Prevent deletion of active subscriptions
        if ($subscription->status === 'active' && $subscription->end_date > now()) {
            return $this->errorResponse(
                'Cannot delete active subscription. Please cancel it first.',
                422
            );
        }

        try {
            // Clear subscription status on the address
            if ($subscription->address_id) {
                UserAddress::where('id', $subscription->address_id)->update([
                    'subscription_status' => null,
                    'subscription_start_date' => null,
                    'subscription_end_date' => null,
                ]);
            }

            $subscription->delete();

            return $this->successResponse(
                null,
                'Subscription deleted successfully'
            );
        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to delete subscription: ' . $e->getMessage(),
                500
            );
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SubscriptionSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            'daffa@gmail.com'   => ['plan' => 'Basic Plan',        'status' => 'active',],
            'sansan@gmail.com'  => ['plan' => 'Professional Plan',  'status' => 'active',],
            'wahyuh@gmail.com'  => ['plan' => 'Enterprise Plan',    'status' => 'pending',],
        ];

        foreach ($users as $email => $config) {
            $user = User::where('email', $email)->first();
            if (!$user) continue;

            $address = UserAddress::where('user_id', $user->id)
                ->where('is_default', true)
                ->first();
            if (!$address) continue;

            $plan = SubscriptionPlan::where('name', $config['plan'])->first();
            if (!$plan) continue;

            $startDate = now()->startOfDay();
            $endDate   = now()->addMonth()->startOfDay();

            DB::transaction(function () use ($user, $address, $plan, $config, $startDate, $endDate) {
                // Skip if subscription already exists for this address
                if (Subscription::where('address_id', $address->id)->exists()) {
                    return;
                }

                Subscription::create([
                    'user_id'              => $user->id,
                    'address_id'           => $address->id,
                    'subscription_plan_id' => $plan->id,
                    'status'               => $config['status'],
                    'start_date'           => $startDate,
                    'end_date'             => $endDate,
                    'amount_paid'          => $plan->price,
                    'payment_method'       => $config['status'] === 'pending' ? null : 'bni',
                    'payment_reference'    => $config['status'] === 'pending' ? null : 'REF-' . strtoupper(substr(md5($user->email), 0, 8)),
                    'auto_renew'           => $config['status'] === 'active',
                    'cancelled_at'         => null,
                    'cancellation_reason'  => null,
                ]);

                // Sync subscription dates to address
                $address->update([
                    'subscription_status'     => $config['status'],
                    'subscription_start_date' => $startDate,
                    'subscription_end_date'   => $endDate,
                ]);
            });
        }
    }
}

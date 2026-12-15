<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentSource;
use App\Enums\PaymentRefundStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionStatus;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\Company;
use App\Models\Order;
use App\Models\PaymentRefundTransaction;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\PaymentTransactionService;
use App\Services\SalesReportingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentRefundsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::query()->withoutGlobalScopes()->where('slug', 'pawhaven')->firstOrFail();
        $this->owner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $this->owner->id,
            'company_id' => $this->company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => true,
        ]);
    }

    public function test_partial_refund_is_reserved_then_completed_by_a_different_manager_and_reported_net(): void
    {
        $branch = $this->createBranch('REFUND-PARTIAL');
        $seller = $this->createEmployee($branch, BusinessAccessService::EMPLOYEE_SELLER);
        $requester = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $approver = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $order = $this->createOrder($branch, $seller, $customer, 5000);
        $payment = $this->verifiedPayment($order, $requester, 5000);
        $key = (string) Str::uuid();

        $this->actingAs($customer)->post(route('orders.refunds.store', $order), [
            'payment_transaction_id' => $payment->id,
            'refund_submission_key' => $key,
            'refund_amount' => '20.00',
            'reason' => 'One item was returned.',
        ])->assertRedirect();

        $refund = PaymentRefundTransaction::query()->sole();
        $this->assertSame(PaymentRefundStatus::Requested, $refund->status);
        $this->assertNull($refund->approved_by_user_id);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status, 'A request alone must not alter the order payment state.');

        $this->actingAs($approver)->post(route('admin.refunds.complete', $refund), [
            'refund_method' => 'cash',
            'completion_note' => 'Cannot skip approval.',
        ])->assertSessionHasErrors('refund');

        $this->actingAs($approver)->post(route('admin.refunds.approve', $refund), [
            'approval_note' => 'Approved for cash counter payout.',
        ])->assertRedirect(route('admin.orders.show', $order));

        $refund->refresh();
        $this->assertSame(PaymentRefundStatus::Approved, $refund->status);
        $this->assertSame($approver->id, $refund->approved_by_user_id);
        $this->assertNotNull($refund->approved_at);
        $this->assertNull($refund->refunded_at);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status, 'Approval alone must not mark the order refunded.');

        $this->actingAs($approver)->post(route('admin.refunds.complete', $refund), [
            'refund_method' => 'cash',
            'completion_note' => 'Returned cash to the customer; counter slip 41.',
        ])->assertRedirect(route('admin.orders.show', $order));

        $refund->refresh();
        $this->assertSame(PaymentRefundStatus::Refunded, $refund->status);
        $this->assertSame($approver->id, $refund->approved_by_user_id);
        $this->assertSame($approver->id, $refund->completed_by_user_id);
        $this->assertSame('cash', $refund->refund_method);
        $this->assertNotNull($refund->approved_at);
        $this->assertNotNull($refund->refunded_at);
        $this->assertSame(PaymentTransactionStatus::Verified, $payment->fresh()->status, 'Refunds never overwrite original payment evidence.');
        $this->assertSame(PaymentStatus::PartiallyRefunded, $order->fresh()->payment_status);
        $this->assertDatabaseHas('payment_refund_events', [
            'payment_refund_transaction_id' => $refund->id,
            'from_status' => 'requested',
            'to_status' => 'approved',
            'actor_user_id' => $approver->id,
        ]);
        $this->assertDatabaseHas('payment_refund_events', [
            'payment_refund_transaction_id' => $refund->id,
            'from_status' => 'approved',
            'to_status' => 'refunded',
            'actor_user_id' => $approver->id,
        ]);

        $summary = app(SalesReportingService::class)->summary(
            app(SalesReportingService::class)->companyOrders(
                app(SalesReportingService::class)->membershipFor($this->owner, BusinessAccessService::OWNER),
            ),
        );
        $this->assertSame(5000, $summary['gross_verified_collections_minor']);
        $this->assertSame(2000, $summary['successful_refunds_minor']);
        $this->assertSame(3000, $summary['net_collected_minor']);
        $this->assertSame(2000, $summary['outstanding_minor']);
    }

    public function test_full_refund_updates_order_only_after_completion_and_preserves_history(): void
    {
        $branch = $this->createBranch('REFUND-FULL');
        $seller = $this->createEmployee($branch, BusinessAccessService::EMPLOYEE_SELLER);
        $manager = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $order = $this->createOrder($branch, $seller, $customer, 5000);
        $payment = $this->verifiedPayment($order, $manager, 5000);
        $payload = [
            'payment_transaction_id' => $payment->id,
            'refund_submission_key' => (string) Str::uuid(),
            'refund_amount' => '50.00',
            'reason' => 'Full refund requested by the Shop Owner.',
        ];
        $this->actingAs($manager)->post(route('admin.orders.refunds.store', $order), $payload)->assertForbidden();
        $this->assertDatabaseCount('payment_refund_transactions', 0);

        $this->actingAs($this->owner)->post(route('admin.orders.refunds.store', $order), $payload)->assertRedirect();
        $refund = PaymentRefundTransaction::query()->sole();

        $this->actingAs($this->owner)->post(route('admin.refunds.approve', $refund), [
            'approval_note' => 'Self-approval attempt.',
        ])->assertForbidden();
        $this->assertSame(PaymentRefundStatus::Requested, $refund->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);

        $this->actingAs($manager)->post(route('admin.refunds.approve', $refund), [
            'approval_note' => 'Manager approved owner-initiated refund.',
        ])->assertRedirect();

        $this->actingAs($this->owner)->post(route('admin.refunds.complete', $refund), [
            'refund_method' => 'bank_transfer',
            'external_reference' => 'SELF-TRX-1',
            'completion_note' => 'Initiator cannot complete their own refund.',
        ])->assertForbidden();

        $this->actingAs($manager)->post(route('admin.refunds.complete', $refund), [
            'refund_method' => 'bank_transfer',
            'external_reference' => 'TRX-REF-42',
            'completion_note' => 'Refund sent; transfer reference recorded in branch book.',
        ])->assertRedirect();

        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertSame(5000, $payment->fresh()->amount_minor);
        $this->assertSame('verified', $payment->fresh()->status->value);
        $this->assertSame(3, $refund->events()->count());
    }

    public function test_refund_cannot_exceed_verified_collection_and_duplicate_request_is_idempotent(): void
    {
        $branch = $this->createBranch('REFUND-LIMIT');
        $seller = $this->createEmployee($branch, BusinessAccessService::EMPLOYEE_SELLER);
        $manager = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $order = $this->createOrder($branch, $seller, $customer, 5000);
        $payment = $this->verifiedPayment($order, $manager, 3000);

        $this->actingAs($customer)->post(route('orders.refunds.store', $order), [
            'payment_transaction_id' => $payment->id,
            'refund_submission_key' => (string) Str::uuid(),
            'refund_amount' => '30.01',
            'reason' => 'Over the amount collected.',
        ])->assertSessionHasErrors('refund_amount');
        $this->assertDatabaseCount('payment_refund_transactions', 0);

        $key = (string) Str::uuid();
        $payload = [
            'payment_transaction_id' => $payment->id,
            'refund_submission_key' => $key,
            'refund_amount' => '20.00',
            'reason' => 'Partial return.',
        ];
        $this->post(route('orders.refunds.store', $order), $payload)->assertRedirect();
        $first = PaymentRefundTransaction::query()->sole();
        $this->post(route('orders.refunds.store', $order), $payload)->assertRedirect();
        $this->assertDatabaseCount('payment_refund_transactions', 1);
        $this->assertDatabaseCount('payment_refund_events', 1);
        $this->assertSame($first->id, PaymentRefundTransaction::query()->sole()->id);
    }

    public function test_pending_and_failed_payments_cannot_be_refunded_as_collected_money(): void
    {
        $branch = $this->createBranch('REFUND-UNVERIFIED');
        $seller = $this->createEmployee($branch, BusinessAccessService::EMPLOYEE_SELLER);
        $manager = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $order = $this->createOrder($branch, $seller, $customer, 5000);

        $this->actingAs($manager);
        $payments = app(PaymentTransactionService::class);
        $pending = $payments->recordBusinessPayment($order, $manager, PaymentMethod::Cash, 2000, null, null, (string) Str::uuid());
        $this->actingAs($customer)->post(route('orders.refunds.store', $order), [
            'payment_transaction_id' => $pending->id,
            'refund_submission_key' => (string) Str::uuid(),
            'refund_amount' => '10.00',
            'reason' => 'Payment was not completed.',
        ])->assertSessionHasErrors('payment');

        $this->actingAs($this->owner);
        $payments->verify($pending, $this->owner, true, 'No corresponding cash received.');
        $this->actingAs($customer)->post(route('orders.refunds.store', $order), [
            'payment_transaction_id' => $pending->id,
            'refund_submission_key' => (string) Str::uuid(),
            'refund_amount' => '10.00',
            'reason' => 'Failed payments are not refundable.',
        ])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('payment_refund_transactions', 0);
    }

    public function test_manager_cannot_review_a_refund_for_another_branch(): void
    {
        $branchA = $this->createBranch('REFUND-SCOPE-A');
        $branchB = $this->createBranch('REFUND-SCOPE-B');
        $seller = $this->createEmployee($branchA, BusinessAccessService::EMPLOYEE_SELLER);
        $requester = $this->createEmployee($branchA, BusinessAccessService::MANAGER);
        $foreignManager = $this->createEmployee($branchB, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $order = $this->createOrder($branchA, $seller, $customer, 5000);
        $payment = $this->verifiedPayment($order, $requester, 5000);
        $refund = $this->requestAsCustomer($customer, $payment, $order, '10.00');

        $this->actingAs($foreignManager)->post(route('admin.refunds.approve', $refund), [
            'approval_note' => 'Wrong branch.',
        ])->assertForbidden();
        $this->assertSame(PaymentRefundStatus::Requested, $refund->fresh()->status);
        $this->assertNull($refund->fresh()->approved_by_user_id);
    }

    public function test_shop_owner_reviews_branchless_online_refund_and_manager_cannot(): void
    {
        $branch = $this->createBranch('REFUND-BRANCHLESS-OTHER');
        $manager = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $this->actingAs($this->owner);
        $order = Order::create([
            'company_id' => $this->company->id,
            'user_id' => $customer->id,
            'order_number' => 'REFUND-ONLINE-'.strtoupper(Str::random(8)),
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'shipping_address' => '1 Online Lane',
            'shipping_city' => 'Online City',
            'status' => OrderStatus::Pending,
            'payment_method' => 'online',
            'payment_status' => PaymentStatus::Paid,
            'subtotal_minor' => 5000,
            'delivery_fee_minor' => 0,
            'total_minor' => 5000,
        ]);
        // Simulate an already verified external/manual payment record; gateway work is out of scope.
        $payment = PaymentTransaction::create([
            'order_id' => $order->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'amount_minor' => 5000,
            'currency' => $order->currency,
            'status' => PaymentTransactionStatus::Verified,
            'source' => PaymentSource::Online,
            'recorded_by_user_id' => $manager->id,
            'verified_by_user_id' => $this->owner->id,
            'verified_at' => now(),
        ]);
        $this->actingAs($this->owner)->post(route('admin.orders.refunds.store', $order), [
            'payment_transaction_id' => $payment->id,
            'refund_submission_key' => (string) Str::uuid(),
            'refund_amount' => '10.00',
            'reason' => 'Shop Owner can initiate branchless online refund.',
        ])->assertRedirect();
        $ownerInitiated = PaymentRefundTransaction::query()->sole();
        $this->actingAs($this->owner)->post(route('admin.refunds.approve', $ownerInitiated), [
            'approval_note' => 'Owner cannot self-approve own request.',
        ])->assertForbidden();
        $this->actingAs($this->owner)->post(route('admin.refunds.reject', $ownerInitiated), [
            'rejection_note' => 'Owner cannot self-reject own request.',
        ])->assertForbidden();

        $refund = $this->requestAsCustomer($customer, $payment, $order, '40.00');

        $this->actingAs($manager)->post(route('admin.refunds.approve', $refund), [
            'approval_note' => 'Manager cannot review a branchless order.',
        ])->assertForbidden();
        $this->actingAs($this->owner)->post(route('admin.refunds.approve', $refund), [
            'approval_note' => 'Approved by Shop Owner for bank payout.',
        ])->assertRedirect();
        $this->actingAs($this->owner)->post(route('admin.refunds.complete', $refund), [
            'refund_method' => 'bank_transfer',
            'external_reference' => 'BNK-2026-88',
            'completion_note' => 'Refund issued to customer; bank confirmation recorded.',
        ])->assertRedirect();
        $this->assertSame(PaymentRefundStatus::Refunded, $refund->fresh()->status);
        $this->assertSame($this->owner->id, $refund->fresh()->approved_by_user_id);
        $this->assertSame($this->owner->id, $refund->fresh()->completed_by_user_id);
    }

    public function test_platform_admin_cannot_approve_internal_business_refund(): void
    {
        $branch = $this->createBranch('REFUND-ADMIN-ISOLATION');
        $seller = $this->createEmployee($branch, BusinessAccessService::EMPLOYEE_SELLER);
        $manager = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $order = $this->createOrder($branch, $seller, $customer, 5000);
        $payment = $this->verifiedPayment($order, $manager, 5000);
        $refund = $this->requestAsCustomer($customer, $payment, $order, '10.00');
        $platformAdmin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);

        $this->actingAs($platformAdmin)->post(route('admin.refunds.approve', $refund), [
            'approval_note' => 'Platform Admin must not manage business refunds.',
        ])->assertForbidden();
        $this->actingAs($platformAdmin)->get(route('admin.refunds.index'))->assertForbidden();
        $this->assertSame(PaymentRefundStatus::Requested, $refund->fresh()->status);
        $this->assertNull($refund->fresh()->approved_by_user_id);
    }

    public function test_shop_owner_can_approve_and_complete_branch_refund_and_approved_can_be_cancelled(): void
    {
        $branch = $this->createBranch('REFUND-OWNER-BRANCH');
        $seller = $this->createEmployee($branch, BusinessAccessService::EMPLOYEE_SELLER);
        $manager = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $order = $this->createOrder($branch, $seller, $customer, 5000);
        $payment = $this->verifiedPayment($order, $manager, 5000);
        $refund = $this->requestAsCustomer($customer, $payment, $order, '30.00');

        // Both Shop Owner and same-branch Manager receive the request notification.
        $this->assertDatabaseHas('in_app_notifications', [
            'recipient_user_id' => $this->owner->id,
            'type' => 'payment.refund_requested',
            'dedupe_key' => "refund:{$refund->id}:requested",
        ]);
        $this->assertDatabaseHas('in_app_notifications', [
            'recipient_user_id' => $manager->id,
            'type' => 'payment.refund_requested',
            'dedupe_key' => "refund:{$refund->id}:requested",
        ]);

        // Shop Owner sees review controls on the branch order and can approve -> reject (cancel) before payout.
        $this->actingAs($this->owner)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Approve refund');

        $this->actingAs($this->owner)->post(route('admin.refunds.approve', $refund), [
            'approval_note' => 'Approved by Shop Owner.',
        ])->assertRedirect();

        $this->assertDatabaseHas('in_app_notifications', [
            'recipient_user_id' => $customer->id,
            'type' => 'order.status_updated',
            'dedupe_key' => "order:{$order->id}:refund_approved:{$refund->id}",
        ]);

        // Non-cash completion requires external_reference.
        $this->actingAs($this->owner)->post(route('admin.refunds.complete', $refund), [
            'refund_method' => 'bkash',
            'completion_note' => 'Missing trx reference.',
        ])->assertSessionHasErrors('external_reference');

        // Cancel approved refund before payout.
        $this->actingAs($this->owner)->post(route('admin.refunds.reject', $refund), [
            'rejection_note' => 'Customer kept the item.',
        ])->assertRedirect();

        $refund->refresh();
        $this->assertSame(PaymentRefundStatus::Rejected, $refund->status);
        $this->assertSame($this->owner->id, $refund->approved_by_user_id);
        $this->assertSame($this->owner->id, $refund->rejected_by_user_id);
        $this->assertNull($refund->refunded_at);

        // Reserved amount is released so a new refund can be requested and completed by Shop Owner.
        $secondRefund = $this->requestAsCustomer($customer, $payment, $order, '50.00');
        $this->actingAs($this->owner)->post(route('admin.refunds.approve', $secondRefund), [
            'approval_note' => 'Approved full refund.',
        ])->assertRedirect();
        $this->actingAs($this->owner)->post(route('admin.refunds.complete', $secondRefund), [
            'refund_method' => 'bkash',
            'external_reference' => 'BKS-99123',
            'completion_note' => 'Sent via bKash merchant wallet.',
        ])->assertRedirect();

        $this->assertSame(PaymentRefundStatus::Refunded, $secondRefund->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertDatabaseHas('in_app_notifications', [
            'recipient_user_id' => $customer->id,
            'dedupe_key' => "order:{$order->id}:refund_completed:{$secondRefund->id}",
        ]);
    }

    public function test_refund_queue_filters_and_enforces_company_and_branch_isolation(): void
    {
        $branchA = $this->createBranch('REFUND-Q-A');
        $branchB = $this->createBranch('REFUND-Q-B');
        $sellerA = $this->createEmployee($branchA, BusinessAccessService::EMPLOYEE_SELLER);
        $managerA = $this->createEmployee($branchA, BusinessAccessService::MANAGER);
        $managerB = $this->createEmployee($branchB, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);

        $orderA = $this->createOrder($branchA, $sellerA, $customer, 4000);
        $paymentA = $this->verifiedPayment($orderA, $managerA, 4000);
        $refundA = $this->requestAsCustomer($customer, $paymentA, $orderA, '15.00');

        $orderB = $this->createOrder($branchB, $sellerA, $customer, 6000);
        $paymentB = $this->verifiedPayment($orderB, $managerB, 6000);
        $refundB = $this->requestAsCustomer($customer, $paymentB, $orderB, '25.00');

        // Inactive Owner membership (e.g., suspended/revoked company access)
        $inactiveOwner = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $inactiveOwner->id,
            'company_id' => $this->company->id,
            'branch_id' => null,
            'role' => BusinessAccessService::OWNER,
            'is_active' => false,
        ]);

        // Employee Seller cannot access refund queue.
        $this->actingAs($sellerA)->get(route('admin.refunds.index'))->assertForbidden();

        // Branch Manager A sees only Branch A refund, not Branch B.
        $this->actingAs($managerA)->get(route('admin.refunds.index', ['status' => 'requested']))
            ->assertOk()
            ->assertSee($orderA->order_number)
            ->assertDontSee($orderB->order_number);

        // Shop Owner sees both Branch A and Branch B refunds, and can approve from queue.
        $this->actingAs($this->owner)->get(route('admin.refunds.index', ['status' => 'requested']))
            ->assertOk()
            ->assertSee($orderA->order_number)
            ->assertSee($orderB->order_number);

        $this->actingAs($this->owner)->post(route('admin.refunds.approve', $refundA), [
            'approval_note' => 'Approved from queue.',
            'redirect_to' => 'queue',
            'queue_status' => 'requested',
        ])->assertRedirect(route('admin.refunds.index', ['status' => 'requested']));

        $this->actingAs($this->owner)->get(route('admin.refunds.index', ['status' => 'approved']))
            ->assertOk()
            ->assertSee($orderA->order_number)
            ->assertDontSee($orderB->order_number);

        // Inactive owner is denied access to queue and refund actions.
        $this->actingAs($inactiveOwner)->get(route('admin.refunds.index'))->assertForbidden();

        $this->actingAs($inactiveOwner)->post(route('admin.refunds.approve', $refundB), [
            'approval_note' => 'Inactive owner attempt.',
        ])->assertForbidden();
    }

    public function test_multiple_partial_refunds_transition_from_paid_to_partially_refunded_then_refunded(): void
    {
        $branch = $this->createBranch('REFUND-MULTI-PARTIAL');
        $seller = $this->createEmployee($branch, BusinessAccessService::EMPLOYEE_SELLER);
        $manager = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $order = $this->createOrder($branch, $seller, $customer, 10000);
        $payment = $this->verifiedPayment($order, $manager, 10000);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);

        // Requested -> Approved -> Rejected does not change Paid status.
        $rejected = $this->requestAsCustomer($customer, $payment, $order, '30.00');
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->actingAs($this->owner)->post(route('admin.refunds.approve', $rejected), [
            'approval_note' => 'Approved first.',
        ])->assertRedirect();
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->actingAs($this->owner)->post(route('admin.refunds.reject', $rejected), [
            'rejection_note' => 'Rejected before payout.',
        ])->assertRedirect();
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);

        // First completed partial refund ($40 of $100) -> PartiallyRefunded.
        $first = $this->requestAsCustomer($customer, $payment, $order, '40.00');
        $this->actingAs($this->owner)->post(route('admin.refunds.approve', $first), [
            'approval_note' => 'Approve partial 1.',
        ])->assertRedirect();
        $this->actingAs($this->owner)->post(route('admin.refunds.complete', $first), [
            'refund_method' => 'cash',
            'completion_note' => 'Paid out $40 cash.',
        ])->assertRedirect();

        $this->assertSame(PaymentStatus::PartiallyRefunded, $order->fresh()->payment_status);
        $this->actingAs($this->owner)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Partially Refunded');

        // Second completed partial refund ($60 of $100) -> Refunded.
        $second = $this->requestAsCustomer($customer, $payment, $order, '60.00');
        $this->actingAs($this->owner)->post(route('admin.refunds.approve', $second), [
            'approval_note' => 'Approve remaining $60.',
        ])->assertRedirect();
        $this->actingAs($this->owner)->post(route('admin.refunds.complete', $second), [
            'refund_method' => 'bank_transfer',
            'external_reference' => 'TRX-PARTIAL-2',
            'completion_note' => 'Paid out remaining $60.',
        ])->assertRedirect();

        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);

        $summary = app(SalesReportingService::class)->summary(
            app(SalesReportingService::class)->companyOrders(
                app(SalesReportingService::class)->membershipFor($this->owner, BusinessAccessService::OWNER),
            ),
        );
        $this->assertSame(10000, $summary['gross_verified_collections_minor']);
        $this->assertSame(10000, $summary['successful_refunds_minor']);
        $this->assertSame(0, $summary['net_collected_minor']);
    }

    public function test_duplicate_and_mismatched_submission_key_race_returns_validation_error_instead_of_server_error(): void
    {
        $branch = $this->createBranch('REFUND-IDEMPOTENCY');
        $seller = $this->createEmployee($branch, BusinessAccessService::EMPLOYEE_SELLER);
        $manager = $this->createEmployee($branch, BusinessAccessService::MANAGER);
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);
        $order = $this->createOrder($branch, $seller, $customer, 5000);
        $payment = $this->verifiedPayment($order, $manager, 5000);
        $key = (string) Str::uuid();

        $this->actingAs($customer)->post(route('orders.refunds.store', $order), [
            'payment_transaction_id' => $payment->id,
            'refund_submission_key' => $key,
            'refund_amount' => '15.00',
            'reason' => 'Initial request.',
        ])->assertRedirect();

        // Matching duplicate returns existing refund cleanly.
        $this->actingAs($customer)->post(route('orders.refunds.store', $order), [
            'payment_transaction_id' => $payment->id,
            'refund_submission_key' => $key,
            'refund_amount' => '15.00',
            'reason' => 'Initial request.',
        ])->assertRedirect();
        $this->assertDatabaseCount('payment_refund_transactions', 1);

        // Mismatched reuse of the same key returns a validation error on refund_submission_key (not 500).
        $this->actingAs($customer)->post(route('orders.refunds.store', $order), [
            'payment_transaction_id' => $payment->id,
            'refund_submission_key' => $key,
            'refund_amount' => '20.00',
            'reason' => 'Different amount with same key.',
        ])->assertSessionHasErrors('refund_submission_key');
        $this->assertDatabaseCount('payment_refund_transactions', 1);

        // Simulate concurrent QueryException race on unique submission_key after pre-check.
        $service = app(\App\Services\PaymentRefundService::class);
        $triggerRace = function () use ($service, $payment, $customer, $key): void {
            \Illuminate\Support\Facades\Event::listen(
                'eloquent.creating: '.PaymentRefundTransaction::class,
                function () use ($key): void {
                    if ($key !== '') {
                        throw new \Illuminate\Database\QueryException(
                            'sqlite',
                            'insert into payment_refund_transactions',
                            [],
                            new \PDOException('UNIQUE constraint failed: payment_refund_transactions.submission_key', 23000),
                        );
                    }
                },
            );
            $service->request($payment, $customer, 2500, 'Concurrent mismatch.', $key);
        };

        try {
            $triggerRace();
            $this->fail('Expected ValidationException was not thrown.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('refund_submission_key', $exception->errors());
        } finally {
            \Illuminate\Support\Facades\Event::forget('eloquent.creating: '.PaymentRefundTransaction::class);
        }

        // Unrelated QueryException (no matching submission_key) must not be swallowed.
        $freshKey = (string) Str::uuid();
        \Illuminate\Support\Facades\Event::listen(
            'eloquent.creating: '.PaymentRefundTransaction::class,
            function (): void {
                throw new \Illuminate\Database\QueryException(
                    'sqlite',
                    'insert into payment_refund_transactions',
                    [],
                    new \PDOException('SQLSTATE[HY000]: General error: disk I/O error'),
                );
            },
        );
        try {
            $service->request($payment, $customer, 1000, 'Unrelated DB error.', $freshKey);
            $this->fail('Expected QueryException was not rethrown.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('disk I/O error', $exception->getMessage());
        } finally {
            \Illuminate\Support\Facades\Event::forget('eloquent.creating: '.PaymentRefundTransaction::class);
        }
    }

    private function createBranch(string $code): Branch
    {
        return Branch::query()->withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Branch '.$code,
            'code' => $code,
            'is_active' => true,
        ]);
    }

    private function createEmployee(Branch $branch, string $role): User
    {
        $user = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
        BusinessMembership::create([
            'user_id' => $user->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'role' => $role,
            'is_active' => true,
        ]);

        return $user;
    }

    private function createOrder(Branch $branch, User $seller, User $customer, int $totalMinor): Order
    {
        $this->actingAs($this->owner);
        $order = Order::create([
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'user_id' => $customer->id,
            'order_number' => 'REFUND-'.strtoupper(Str::random(10)),
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'shipping_address' => '1 Refund Lane',
            'shipping_city' => 'Refund City',
            'status' => OrderStatus::Pending,
            'payment_method' => 'cash',
            'payment_status' => PaymentStatus::Pending,
            'subtotal_minor' => $totalMinor,
            'delivery_fee_minor' => 0,
            'total_minor' => $totalMinor,
        ]);
        $order->forceFill(['employee_seller_id' => $seller->id])->save();

        return $order;
    }

    private function verifiedPayment(Order $order, User $recorder, int $amountMinor): PaymentTransaction
    {
        $this->actingAs($recorder);
        $payment = app(PaymentTransactionService::class)->recordBusinessPayment(
            $order,
            $recorder,
            PaymentMethod::Cash,
            $amountMinor,
            null,
            'Cash recorded by branch staff.',
            (string) Str::uuid(),
        );
        $this->actingAs($this->owner);
        app(PaymentTransactionService::class)->verify($payment, $this->owner, false, 'Shop Owner confirmed independent count.');

        return $payment->fresh();
    }

    private function requestAsCustomer(User $customer, PaymentTransaction $payment, Order $order, string $amount): PaymentRefundTransaction
    {
        $this->actingAs($customer)->post(route('orders.refunds.store', $order), [
            'payment_transaction_id' => $payment->id,
            'refund_submission_key' => (string) Str::uuid(),
            'refund_amount' => $amount,
            'reason' => 'Customer refund request.',
        ])->assertRedirect();

        return PaymentRefundTransaction::query()->where('payment_transaction_id', $payment->id)->latest('id')->firstOrFail();
    }
}

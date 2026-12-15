<?php

namespace App\Services;

use App\Models\AdoptionInquiry;
use App\Models\AdoptionInquiryMessage;
use App\Models\BusinessMembership;
use App\Models\InAppNotification;
use App\Models\Order;
use App\Models\PetListing;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class InAppNotificationService
{
    public const FEED_LIMIT = 8;

    public function __construct(
        private readonly BusinessAccessService $businessAccess,
    ) {}

    /**
     * Dispatch a notification after transaction commit with database-level deduplication.
     *
     * @param  array<string, mixed>  $meta
     */
    public function send(
        User|int $recipient,
        string $category,
        string $type,
        string $title,
        string $body,
        ?string $actionUrl = null,
        ?int $companyId = null,
        ?int $branchId = null,
        string $severity = 'info',
        array $meta = [],
        ?string $dedupeKey = null,
    ): void {
        $recipientId = $recipient instanceof User ? (int) $recipient->getKey() : (int) $recipient;
        if ($recipientId <= 0) {
            return;
        }

        $safeUrl = $this->sanitizeInternalUrl($actionUrl);
        $safeTitle = Str::limit(trim($title), 160, '');
        $safeBody = Str::limit(trim($body), 400, '');
        $safeDedupeKey = $dedupeKey !== null ? Str::limit(trim($dedupeKey), 120, '') : null;

        DB::afterCommit(function () use (
            $recipientId,
            $companyId,
            $branchId,
            $category,
            $type,
            $severity,
            $safeTitle,
            $safeBody,
            $safeUrl,
            $meta,
            $safeDedupeKey
        ): void {
            if (! Schema::hasTable('in_app_notifications')) {
                return;
            }

            $now = now();
            $encodedMeta = $meta === [] ? null : json_encode($meta);

            InAppNotification::query()->insertOrIgnore([[
                'recipient_user_id' => $recipientId,
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'category' => Str::limit($category, 40, ''),
                'type' => Str::limit($type, 80, ''),
                'severity' => in_array($severity, ['info', 'warning', 'urgent'], true) ? $severity : 'info',
                'title' => $safeTitle,
                'body' => $safeBody,
                'action_url' => $safeUrl,
                'meta' => $encodedMeta,
                'dedupe_key' => $safeDedupeKey,
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]]);
        });
    }

    /**
     * @param  iterable<User|int>  $recipients
     * @param  array<string, mixed>  $meta
     */
    public function sendToMany(
        iterable $recipients,
        string $category,
        string $type,
        string $title,
        string $body,
        ?string $actionUrl = null,
        ?int $companyId = null,
        ?int $branchId = null,
        string $severity = 'info',
        array $meta = [],
        ?string $dedupeKey = null,
    ): void {
        $seen = [];
        foreach ($recipients as $recipient) {
            $id = $recipient instanceof User ? (int) $recipient->getKey() : (int) $recipient;
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;

            $this->send(
                recipient: $id,
                category: $category,
                type: $type,
                title: $title,
                body: $body,
                actionUrl: $actionUrl,
                companyId: $companyId,
                branchId: $branchId,
                severity: $severity,
                meta: $meta,
                dedupeKey: $dedupeKey,
            );
        }
    }

    /**
     * Trigger a low-stock alert only when stock crosses from above threshold to at/below threshold.
     */
    public function notifyLowStockCrossing(
        Product $product,
        int $previousStock,
        int $newStock,
        string $episodeKey,
    ): void {
        $threshold = (int) $product->low_stock_threshold;
        if ($previousStock <= $threshold || $newStock > $threshold) {
            return;
        }

        $companyId = (int) $product->company_id;
        $branchId = $product->branch_id !== null ? (int) $product->branch_id : null;
        $dedupeKey = "low_stock:product:{$product->id}:{$episodeKey}";

        $title = "Low stock alert: {$product->name}";
        $body = "SKU {$product->sku} dropped to {$newStock} (threshold: {$threshold}).";
        $meta = ['product_id' => $product->id, 'sku' => $product->sku];

        foreach ($this->shopOwners($companyId) as $owner) {
            $this->send(
                recipient: $owner,
                category: 'inventory',
                type: 'inventory.low_stock',
                title: $title,
                body: $body,
                actionUrl: route('admin.inventory.index', ['search' => $product->sku], false),
                companyId: $companyId,
                branchId: $branchId,
                severity: $newStock <= 0 ? 'urgent' : 'warning',
                meta: $meta,
                dedupeKey: $dedupeKey,
            );
        }

        if ($branchId !== null) {
            foreach ($this->branchManagers($companyId, $branchId) as $manager) {
                $this->send(
                    recipient: $manager,
                    category: 'inventory',
                    type: 'inventory.low_stock',
                    title: $title,
                    body: $body,
                    actionUrl: route('admin.inventory.index', ['search' => $product->sku], false),
                    companyId: $companyId,
                    branchId: $branchId,
                    severity: $newStock <= 0 ? 'urgent' : 'warning',
                    meta: $meta,
                    dedupeKey: $dedupeKey,
                );
            }
        }
    }

    public function notifyShopOrderCreated(Order $order): void
    {
        if ($order->company_id === null) {
            return;
        }

        $companyId = (int) $order->company_id;
        $branchId = $order->branch_id !== null ? (int) $order->branch_id : null;
        $dedupeKey = "order:{$order->id}:created";

        if ($order->user_id !== null) {
            $this->send(
                recipient: (int) $order->user_id,
                category: 'orders',
                type: 'order.created',
                title: "Order {$order->order_number} placed",
                body: "We received your order {$order->order_number} and it is pending confirmation.",
                actionUrl: route('dashboard', [], false),
                companyId: null,
                branchId: null,
                severity: 'info',
                meta: ['order_id' => $order->id, 'order_number' => $order->order_number],
                dedupeKey: $dedupeKey,
            );
        }

        $adminUrl = route('admin.orders.show', $order, false);
        $adminTitle = "New order {$order->order_number}";
        $adminBody = "{$order->customer_name} placed a new shop order.";

        $this->sendToMany(
            recipients: $this->shopOwners($companyId),
            category: 'orders',
            type: 'order.created',
            title: $adminTitle,
            body: $adminBody,
            actionUrl: $adminUrl,
            companyId: $companyId,
            branchId: $branchId,
            severity: 'info',
            meta: ['order_id' => $order->id, 'order_number' => $order->order_number],
            dedupeKey: $dedupeKey,
        );

        if ($branchId !== null) {
            $this->sendToMany(
                recipients: $this->branchManagers($companyId, $branchId),
                category: 'orders',
                type: 'order.created',
                title: $adminTitle,
                body: $adminBody,
                actionUrl: $adminUrl,
                companyId: $companyId,
                branchId: $branchId,
                severity: 'info',
                meta: ['order_id' => $order->id, 'order_number' => $order->order_number],
                dedupeKey: $dedupeKey,
            );
        }
    }

    public function notifyOrderStatusUpdated(Order $order, string $eventKey, string $title, string $body, string $severity = 'info'): void
    {
        if ($order->user_id === null) {
            return;
        }

        $this->send(
            recipient: (int) $order->user_id,
            category: 'orders',
            type: 'order.status_updated',
            title: $title,
            body: $body,
            actionUrl: route('dashboard', [], false),
            companyId: null,
            branchId: null,
            severity: $severity,
            meta: ['order_id' => $order->id, 'order_number' => $order->order_number],
            dedupeKey: "order:{$order->id}:{$eventKey}",
        );
    }

    public function notifyListingModerated(PetListing $listing, bool $approved, ?string $note = null): void
    {
        $statusWord = $approved ? 'approved and published' : str_replace('_', ' ', $listing->status->value);
        $body = "Your listing \"{$listing->title}\" was {$statusWord}."
            .($note ? " Note: {$note}" : '');
        $actionUrl = $listing->isCustomerOwned()
            ? route('customer.adoptions.edit', $listing, false)
            : route('seller.listings.edit', $listing, false);

        $this->send(
            recipient: (int) $listing->seller_id,
            category: 'marketplace',
            type: 'listing.moderated',
            title: $approved ? 'Listing approved' : 'Listing moderation update',
            body: $body,
            actionUrl: $actionUrl,
            companyId: null,
            branchId: null,
            severity: $approved ? 'info' : 'warning',
            meta: ['pet_listing_id' => $listing->id],
            dedupeKey: "listing:{$listing->id}:moderated:{$listing->status->value}:".md5((string) $note),
        );
    }

    public function notifyAdoptionInquiryReceived(AdoptionInquiry $inquiry): void
    {
        $inquiry->loadMissing(['petListing', 'applicant', 'assignedCoordinator']);
        $listing = $inquiry->petListing;

        if ($listing === null) {
            return;
        }

        $recipients = collect();
        if ($inquiry->assigned_coordinator_id !== null) {
            $coordinator = User::query()->find($inquiry->assigned_coordinator_id);
            if ($coordinator instanceof User) {
                $recipients->push($coordinator);
            }
        }

        if ($inquiry->company_id !== null) {
            $recipients = $recipients->merge($this->shopOwners((int) $inquiry->company_id));
        }

        $recipients = $recipients->unique('id')->values();
        if ($recipients->isEmpty()) {
            return;
        }

        $this->sendToMany(
            recipients: $recipients,
            category: 'marketplace',
            type: 'adoption_inquiry.created',
            title: "New adoption case {$inquiry->inquiry_number}",
            body: "A new adoption application was submitted for \"{$listing->title}\".",
            actionUrl: route('admin.adoption-cases.show', $inquiry, false),
            companyId: $inquiry->company_id,
            branchId: $inquiry->branch_id,
            severity: 'info',
            meta: ['adoption_inquiry_id' => $inquiry->id, 'pet_listing_id' => $listing->id],
            dedupeKey: "adoption_inquiry:{$inquiry->id}:created",
        );
    }

    public function notifyAdoptionCaseUnassigned(AdoptionInquiry $inquiry): void
    {
        $inquiry->loadMissing('petListing');
        $companyId = $inquiry->company_id;
        if ($companyId === null) {
            return;
        }

        $owners = $this->shopOwners((int) $companyId);
        if ($owners->isEmpty()) {
            return;
        }

        $this->sendToMany(
            recipients: $owners,
            category: 'marketplace',
            type: 'adoption_inquiry.unassigned',
            title: "Unassigned adoption case {$inquiry->inquiry_number}",
            body: "No active Branch Manager was available for \"{$inquiry->petListing?->title}\". Assign a coordinator.",
            actionUrl: route('admin.adoption-cases.show', $inquiry, false),
            companyId: $companyId,
            branchId: $inquiry->branch_id,
            severity: 'warning',
            meta: ['adoption_inquiry_id' => $inquiry->id],
            dedupeKey: "adoption_inquiry:{$inquiry->id}:unassigned",
        );
    }

    public function notifyAdoptionChannelMessage(AdoptionInquiry $inquiry, AdoptionInquiryMessage $message, User $sender): void
    {
        $inquiry->loadMissing('petListing');
        $listing = $inquiry->petListing;
        if ($listing === null) {
            return;
        }

        $isFromCustomer = $sender->isCustomer();
        if ($isFromCustomer) {
            $recipients = collect();
            if ($inquiry->assigned_coordinator_id !== null) {
                $coordinator = User::query()->find($inquiry->assigned_coordinator_id);
                if ($coordinator instanceof User && (int) $coordinator->id !== (int) $sender->id) {
                    $recipients->push($coordinator);
                }
            } elseif ($inquiry->company_id !== null) {
                $recipients = $this->shopOwners((int) $inquiry->company_id);
            }

            if ($recipients->isEmpty()) {
                return;
            }

            $channelLabel = $message->channel === AdoptionInquiryMessage::CHANNEL_OWNER ? 'pet owner' : 'applicant';
            $this->sendToMany(
                recipients: $recipients,
                category: 'marketplace',
                type: 'adoption_inquiry.customer_message',
                title: "Coordinator message on {$inquiry->inquiry_number}",
                body: "New message from {$channelLabel} regarding \"{$listing->title}\".",
                actionUrl: route('admin.adoption-cases.show', $inquiry, false),
                companyId: $inquiry->company_id,
                branchId: $inquiry->branch_id,
                severity: 'info',
                meta: ['adoption_inquiry_id' => $inquiry->id, 'channel' => $message->channel],
                dedupeKey: "adoption_inquiry:{$inquiry->id}:msg:{$message->id}",
            );

            return;
        }

        $recipientId = $message->channel === AdoptionInquiryMessage::CHANNEL_OWNER
            ? (int) $listing->seller_id
            : (int) $inquiry->applicant_user_id;

        if ($recipientId <= 0 || $recipientId === (int) $sender->id) {
            return;
        }

        $this->send(
            recipient: $recipientId,
            category: 'marketplace',
            type: 'adoption_inquiry.coordinator_reply',
            title: "Coordinator update on {$inquiry->inquiry_number}",
            body: "Your PawHaven coordinator sent a message regarding \"{$listing->title}\".",
            actionUrl: route('customer.adoption-inquiries.show', $inquiry, false),
            severity: 'info',
            meta: ['adoption_inquiry_id' => $inquiry->id, 'channel' => $message->channel],
            dedupeKey: "adoption_inquiry:{$inquiry->id}:msg:{$message->id}",
        );
    }

    public function notifyAdoptionCaseReassigned(AdoptionInquiry $inquiry, ?User $newCoordinator): void
    {
        $inquiry->loadMissing('petListing');
        $recipients = collect();

        if ($newCoordinator instanceof User) {
            $recipients->push($newCoordinator);
        }
        if ($inquiry->company_id !== null) {
            $recipients = $recipients->merge($this->shopOwners((int) $inquiry->company_id));
        }

        $recipients = $recipients->unique('id')->values();
        if ($recipients->isEmpty()) {
            return;
        }

        $coordName = $newCoordinator->name ?? 'Unassigned';
        $this->sendToMany(
            recipients: $recipients,
            category: 'marketplace',
            type: 'adoption_inquiry.reassigned',
            title: "Coordinator updated on {$inquiry->inquiry_number}",
            body: "Case {$inquiry->inquiry_number} is now assigned to {$coordName}.",
            actionUrl: route('admin.adoption-cases.show', $inquiry, false),
            companyId: $inquiry->company_id,
            branchId: $inquiry->branch_id,
            severity: 'info',
            meta: ['adoption_inquiry_id' => $inquiry->id],
            dedupeKey: "adoption_inquiry:{$inquiry->id}:reassigned:".($newCoordinator->id ?? 0).':'.now()->timestamp,
        );
    }

    public function notifyAdoptionCaseRecommended(AdoptionInquiry $inquiry, User $coordinator): void
    {
        $inquiry->loadMissing('petListing');
        if ($inquiry->company_id === null) {
            return;
        }

        $owners = $this->shopOwners((int) $inquiry->company_id);
        if ($owners->isEmpty()) {
            return;
        }

        $this->sendToMany(
            recipients: $owners,
            category: 'marketplace',
            type: 'adoption_inquiry.recommended',
            title: "Recommendation ready: {$inquiry->inquiry_number}",
            body: "{$coordinator->name} recommended '{$inquiry->recommended_outcome}' for \"{$inquiry->petListing?->title}\".",
            actionUrl: route('admin.adoption-cases.show', $inquiry, false),
            companyId: $inquiry->company_id,
            branchId: $inquiry->branch_id,
            severity: 'info',
            meta: ['adoption_inquiry_id' => $inquiry->id],
            dedupeKey: "adoption_inquiry:{$inquiry->id}:recommended:".now()->timestamp,
        );
    }

    public function notifyAdoptionCaseDecision(AdoptionInquiry $inquiry): void
    {
        $inquiry->loadMissing('petListing');
        $listing = $inquiry->petListing;
        if ($listing === null) {
            return;
        }

        $statusLabel = ucfirst($inquiry->status->value);
        $severity = $inquiry->status->value === 'declined' ? 'warning' : 'info';

        foreach (array_unique([(int) $inquiry->applicant_user_id, (int) $listing->seller_id]) as $customerId) {
            if ($customerId <= 0) {
                continue;
            }

            $this->send(
                recipient: $customerId,
                category: 'marketplace',
                type: 'adoption_inquiry.decision',
                title: "Case {$inquiry->inquiry_number}: {$statusLabel}",
                body: "Adoption case {$inquiry->inquiry_number} for \"{$listing->title}\" is now {$inquiry->status->value}.",
                actionUrl: route('customer.adoption-inquiries.show', $inquiry, false),
                severity: $severity,
                meta: ['adoption_inquiry_id' => $inquiry->id],
                dedupeKey: "adoption_inquiry:{$inquiry->id}:decision:{$inquiry->status->value}:{$customerId}:".now()->timestamp,
            );
        }

        if ($inquiry->assigned_coordinator_id !== null) {
            $this->send(
                recipient: (int) $inquiry->assigned_coordinator_id,
                category: 'marketplace',
                type: 'adoption_inquiry.decision',
                title: "Case {$inquiry->inquiry_number}: {$statusLabel}",
                body: "Case {$inquiry->inquiry_number} for \"{$listing->title}\" was updated to {$inquiry->status->value}.",
                actionUrl: route('admin.adoption-cases.show', $inquiry, false),
                companyId: $inquiry->company_id,
                branchId: $inquiry->branch_id,
                severity: $severity,
                meta: ['adoption_inquiry_id' => $inquiry->id],
                dedupeKey: "adoption_inquiry:{$inquiry->id}:decision_coord:{$inquiry->status->value}:".now()->timestamp,
            );
        }
    }

    public function notifyAdoptionInquiryStatusChanged(AdoptionInquiry $inquiry, User $actor): void
    {
        $this->notifyAdoptionCaseDecision($inquiry);
    }

    public function notifyListingSubmittedForReview(PetListing $listing): void
    {
        $admins = $this->platformAdmins();
        $this->sendToMany(
            recipients: $admins,
            category: 'marketplace',
            type: 'listing.pending_review',
            title: 'Listing awaiting moderation',
            body: "\"{$listing->title}\" was submitted for marketplace review.",
            actionUrl: route('admin.marketplace.listings.show', $listing, false),
            companyId: null,
            branchId: null,
            severity: 'info',
            meta: ['pet_listing_id' => $listing->id],
            dedupeKey: "listing:{$listing->id}:submitted:".time(),
        );
    }

    /**
     * @return array{unread_count: int, items: list<array{id: int, category: string, severity: string, title: string, body: string, is_read: bool, created_at_human: string, open_url: string, read_url: string}>}
     */
    public function feedFor(User $user, int $limit = self::FEED_LIMIT): array
    {
        if (! Schema::hasTable('in_app_notifications')) {
            return ['unread_count' => 0, 'items' => []];
        }

        $baseQuery = InAppNotification::query()->visibleTo($user, $this->businessAccess);
        $unreadCount = (clone $baseQuery)->whereNull('read_at')->count();
        $items = array_values((clone $baseQuery)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (InAppNotification $item): array => [
                'id' => (int) $item->id,
                'category' => (string) $item->category,
                'severity' => (string) $item->severity,
                'title' => (string) $item->title,
                'body' => (string) $item->body,
                'is_read' => $item->read_at !== null,
                'created_at_human' => $item->created_at?->diffForHumans() ?? 'Just now',
                'open_url' => route('notifications.open', $item),
                'read_url' => route('notifications.read', $item),
            ])
            ->all());

        return [
            'unread_count' => $unreadCount,
            'items' => $items,
        ];
    }

    public function markAsRead(User $user, InAppNotification $notification): bool
    {
        $visible = InAppNotification::query()
            ->visibleTo($user, $this->businessAccess)
            ->whereKey($notification->getKey())
            ->first();

        if (! $visible instanceof InAppNotification) {
            return false;
        }

        if ($visible->read_at === null) {
            $visible->forceFill(['read_at' => now()])->save();
        }

        return true;
    }

    public function markAllAsRead(User $user): int
    {
        if (! Schema::hasTable('in_app_notifications')) {
            return 0;
        }

        return InAppNotification::query()
            ->visibleTo($user, $this->businessAccess)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function safeResolveActionUrl(InAppNotification $notification, User $user): string
    {
        $sanitized = $this->sanitizeInternalUrl($notification->action_url);
        if ($sanitized !== null) {
            return $sanitized;
        }

        if ($user->isAdmin() || $this->businessAccess->hasBusinessAccess($user)) {
            return route('admin.dashboard');
        }

        if ($user->isSeller()) {
            return route('seller.dashboard');
        }

        return route('notifications.index');
    }

    public function sanitizeInternalUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        $parsed = parse_url($trimmed);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (is_array($parsed) && isset($parsed['host']) && is_string($appHost) && strcasecmp($parsed['host'], $appHost) === 0) {
            $path = $parsed['path'] ?? '/';
            $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';

            return (str_starts_with($path, '/') ? $path : '/'.$path).$query;
        }

        return null;
    }

    /** @return Collection<int, User> */
    public function shopOwners(int $companyId): Collection
    {
        $userIds = BusinessMembership::query()
            ->where('company_id', $companyId)
            ->where('role', BusinessAccessService::OWNER)
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->pluck('user_id');

        if ($userIds->isEmpty()) {
            return collect();
        }

        return User::query()->whereIn('id', $userIds)->where('role', 'admin')->get();
    }

    /** @return Collection<int, User> */
    public function branchManagers(int $companyId, int $branchId): Collection
    {
        $userIds = BusinessMembership::query()
            ->where('company_id', $companyId)
            ->where('branch_id', $branchId)
            ->where('role', BusinessAccessService::MANAGER)
            ->where('is_active', true)
            ->pluck('user_id');

        if ($userIds->isEmpty()) {
            return collect();
        }

        return User::query()->whereIn('id', $userIds)->where('role', 'staff')->get();
    }

    /** @return Collection<int, User> */
    public function platformAdmins(): Collection
    {
        return User::query()->where('role', 'admin')->get();
    }
}

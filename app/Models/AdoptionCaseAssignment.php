<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['reason'])]
class AdoptionCaseAssignment extends Model
{
    /**
     * @return BelongsTo<AdoptionInquiry, $this>
     */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(AdoptionInquiry::class, 'adoption_inquiry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function previousCoordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_coordinator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function newCoordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'new_coordinator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['body'])]
class AdoptionCaseNote extends Model
{
    protected static function booted(): void
    {
        static::creating(function (AdoptionCaseNote $note): void {
            $inquiry = $note->inquiry()->first();
            $author = User::query()->find($note->author_user_id);

            if ($inquiry === null || $author === null) {
                throw ValidationException::withMessages([
                    'author_user_id' => 'Internal case notes require a valid inquiry and staff/owner author.',
                ]);
            }

            if ($author->isCustomer() || $author->isSeller()) {
                throw ValidationException::withMessages([
                    'author_user_id' => 'Customers and marketplace sellers cannot create internal case notes.',
                ]);
            }
        });
    }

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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}

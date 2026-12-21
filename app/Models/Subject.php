<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Services\UrlObfuscator;

class Subject extends Model
{
    use HasFactory;

    public const STATUS_APPROVED = 'approved';
    public const STATUS_PENDING = 'pending';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'name',
        'description',
        'status',
        'created_by_user_id',
    ];

    protected $attributes = [
        'status' => self::STATUS_APPROVED,
    ];

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeAvailableForTutor($query, ?int $userId = null)
    {
        return $query->where(function ($q) use ($userId) {
            $q->where('status', self::STATUS_APPROVED);
            if ($userId) {
                $q->orWhere(function ($sub) use ($userId) {
                    $sub->where('created_by_user_id', $userId)
                        ->where('status', self::STATUS_PENDING);
                });
            }
        });
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Encrypted + readable slug token for public subject filter URLs.
     */
    public function getObfuscatedIdAttribute(): string
    {
        return UrlObfuscator::createSeoUrl($this->id, $this->name ?? 'subject');
    }

    /**
     * Reuse an existing subject match (case-insensitive) or create a pending custom subject for review.
     */
    public static function resolveOrCreateCustom(string $rawName, int $userId): ?self
    {
        $normalized = preg_replace('/\s+/', ' ', trim($rawName));
        if ($normalized === '' || $normalized === null) {
            return null;
        }

        $existing = static::whereRaw('LOWER(name) = ?', [mb_strtolower($normalized)])->first();
        if ($existing) {
            return $existing;
        }

        return static::create([
            'name' => $normalized,
            'status' => self::STATUS_PENDING,
            'created_by_user_id' => $userId,
        ]);
    }

    /**
     * Get the videos that belong to this subject (many-to-many).
     */
    public function videos()
    {
        return $this->belongsToMany(Video::class);
    }

    /**
     * Get the primary videos for this subject (one-to-many).
     */
    public function primaryVideos()
    {
        return $this->hasMany(Video::class, 'subject_id');
    }

    /**
     * Get the quizzes associated with this subject.
     */
    public function quizzes()
    {
        return $this->hasMany(\App\Models\Quiz::class, 'subject_id');
    }

    /**
     * Get the tutor subjects for this subject.
     */
    public function tutorSubjects()
    {
        return $this->hasMany(TutorSubject::class, 'subject_id');
    }

    /**
     * Get the curricula associated with this subject.
     */
    public function curricula()
    {
        return $this->hasMany(Curriculum::class, 'subject_id');
    }

    /**
     * Get the textbooks associated with this subject.
     */
    public function textbooks()
    {
        return $this->hasMany(Textbook::class, 'subject_id');
    }
}

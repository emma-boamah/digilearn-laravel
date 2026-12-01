<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'tutor_id',
        'subject_id',
        'credits_paid',
        'commission_amount',
        'start_time',
        'end_time',
        'status',
        'meeting_link',
        'tutor_notes',
        'student_rating',
        'student_feedback',
        'decline_reason',
        'cancelled_by',
        'cancellation_reason',
    ];

    protected $casts = [
        'credits_paid' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'student_rating' => 'integer',
    ];

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function tutor()
    {
        return $this->belongsTo(User::class, 'tutor_id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function virtualClass()
    {
        return $this->hasOne(VirtualClass::class, 'booking_id');
    }

    /**
     * Extract the classroom room ID when meeting_link points to DigiLearn's built-in classroom.
     */
    public function getClassroomRoomIdAttribute(): ?string
    {
        if ($this->relationLoaded('virtualClass') && $this->virtualClass) {
            return $this->virtualClass->room_id;
        }

        if (!$this->meeting_link) {
            return null;
        }

        $path = parse_url($this->meeting_link, PHP_URL_PATH) ?: '';
        if (preg_match('#/dashboard/classroom/([A-Za-z0-9_-]+)$#', $path, $matches)) {
            return $matches[1];
        }

        return null;
    }

    public function isInternalClassroom(): bool
    {
        return $this->classroom_room_id !== null;
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending_scheduling');
    }

    public function scopeUpcoming($query)
    {
        return $query->whereIn('status', ['scheduled', 'confirmed']);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }
}

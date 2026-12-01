<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon; // Import Carbon for date/time operations

class VirtualClass extends Model
{
    use HasFactory;

    protected $fillable = [
        'tutor_id',
        'booking_id',
        'grade_level',
        'room_id',
        'type',
        'is_active',
        'is_locked',
        'topic',
        'start_time',
        'started_at',
        'end_time',
        'ended_at',
        'status', // scheduled, active, ended, cancelled
        'whiteboard_state',
        'materials',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_locked' => 'boolean',
        'start_time' => 'datetime',
        'started_at' => 'datetime',
        'end_time' => 'datetime',
        'ended_at' => 'datetime',
        'materials' => 'array',
    ];

    public function tutor()
    {
        return $this->belongsTo(User::class, 'tutor_id');
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function messages()
    {
        return $this->hasMany(ClassroomMessage::class, 'virtual_class_id')->orderBy('id');
    }

    public function participantLogs()
    {
        return $this->hasMany(ClassroomParticipant::class, 'virtual_class_id');
    }

    public function participants()
    {
        return $this->hasMany(User::class, 'current_room_id', 'room_id');
    }

    public function isHost(User $user): bool
    {
        return (int) $this->tutor_id === (int) $user->id;
    }

    public function isEnded(): bool
    {
        return in_array($this->status, ['ended', 'cancelled'], true)
            || ($this->ended_at !== null && !$this->is_active);
    }

    /**
     * Scope for active classes
     * A class is considered active if:
     * 1. Its 'is_active' flag is true.
     * 2. Its 'start_time' is in the past or present.
     * 3. Its 'end_time' is in the future or present.
     * 4. Its 'status' is 'active' or 'scheduled' (if scheduled_at is in the future).
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
                     ->where('start_time', '<=', now())
                     ->where('end_time', '>=', now())
                     ->whereIn('status', ['active', 'scheduled']); // Consider 'scheduled' if within time frame
    }

    /**
     * Scope for classes by grade level
     */
    public function scopeForGrade($query, $gradeLevel)
    {
        return $query->where('grade_level', $gradeLevel);
    }

    /**
     * Check if the class is currently live.
     */
    public function isLive()
    {
        return $this->is_active &&
               $this->start_time &&
               $this->end_time &&
               Carbon::now()->between($this->start_time, $this->end_time);
    }

    /**
     * Get the remaining time until the class ends, or 0 if already ended.
     */
    public function getRemainingTimeAttribute()
    {
        if ($this->end_time && Carbon::now()->lt($this->end_time)) {
            return Carbon::now()->diffInMinutes($this->end_time);
        }
        return 0;
    }
}

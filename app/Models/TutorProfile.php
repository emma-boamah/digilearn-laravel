<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TutorProfile extends Model
{
    use HasFactory;

    public const YOUTUBE_URL_REGEX = '/^https?:\/\/(?:[\w-]+\.)?(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:embed\/|shorts\/|live\/|v\/|watch\?(?:.*&)?v=))([A-Za-z0-9_-]{11})(?:[?&#].*)?$/i';

    protected $fillable = [
        'user_id',
        'legal_name',
        'bio',
        'tagline',
        'qualifications',
        'intro_video_url',
        'scheduling_link',
        'scheduling_preference',
        'headshot_path',
        'id_type',
        'id_document_path',
        'id_document_back_path',
        'tax_document_path',
        'certificates_path',
        'test_video_path',
        'communication_handle',
        'admin_support_phone',
        'payout_method',
        'payout_momo_network',
        'payout_momo_number',
        'payout_bank_name',
        'payout_bank_account_name',
        'payout_bank_account_number',
        'payout_bank_branch',
        'is_approved',
        'is_verified',
        'availability_status',
    ];

    protected $casts = [
        'is_approved' => 'boolean',
        'is_verified' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tutorSubjects()
    {
        return $this->hasMany(TutorSubject::class, 'user_id', 'user_id');
    }

    public function getMinRateAttribute()
    {
        return $this->tutorSubjects->min('hourly_rate') ?? 0;
    }

    public function getMaxRateAttribute()
    {
        return $this->tutorSubjects->max('hourly_rate') ?? 0;
    }

    public function getRateRangeAttribute()
    {
        $min = $this->min_rate;
        $max = $this->max_rate;

        if ($min == 0 && $max == 0) return 'GHS 0.00';
        if ($min == $max) return 'GHS ' . number_format($min, 2);
        return 'GHS ' . number_format($min, 2) . ' - ' . number_format($max, 2);
    }

    /**
     * Extract the 11-character YouTube video ID from intro_video_url when present.
     */
    public function getIntroYoutubeIdAttribute(): ?string
    {
        if (empty($this->intro_video_url)) {
            return null;
        }

        if (preg_match(self::YOUTUBE_URL_REGEX, trim((string) $this->intro_video_url), $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Get the YouTube HQ thumbnail URL for the tutor's intro video, if available.
     */
    public function getIntroVideoThumbnailUrlAttribute(): ?string
    {
        $youtubeId = $this->intro_youtube_id;
        return $youtubeId ? "https://img.youtube.com/vi/{$youtubeId}/hqdefault.jpg" : null;
    }

    /**
     * Get the clean embed URL for the tutor's intro video.
     */
    public function getIntroVideoEmbedUrlAttribute(): ?string
    {
        if (empty($this->intro_video_url)) {
            return null;
        }

        $youtubeId = $this->intro_youtube_id;
        if ($youtubeId) {
            return "https://www.youtube.com/embed/{$youtubeId}";
        }

        return $this->intro_video_url;
    }
}

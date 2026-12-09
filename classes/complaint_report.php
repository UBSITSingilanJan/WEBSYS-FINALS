<?php

final class ComplaintReport
{
    public const CATEGORIES = [
        'Noise Complaint',
        'Public Disturbance',
        'Sanitation and Waste',
        'Roads and Drainage',
        'Stray Animals',
        'Neighbor Dispute',
        'Public Safety',
        'Other',
    ];

    public const MEDIA_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
        'video/x-msvideo' => 'avi',
    ];

    public const MAX_MEDIA_SIZE = 35 * 1024 * 1024;
}

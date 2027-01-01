<?php

namespace App\Notifications;

/** The registrar gave the teacher more time to submit a period's grades. */
class GradeUploadExtended extends SisNotification
{
    public function __construct(
        private int $schoolYearId,
        private string $period,
        private string $until,
    ) {}

    public function category(): string
    {
        return 'grades';
    }

    public function databaseType(object $notifiable): string
    {
        return 'grades.more_time';
    }

    public function subject(): ?array
    {
        return ['type' => 'school_year', 'id' => $this->schoolYearId];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => "You have more time for {$this->period} grades",
            'body' => "You can enter and submit them until {$this->until}.",
            'actor' => null,
            'link' => [
                'screen' => 'classes',
                'params' => [
                    'school_year_id' => $this->schoolYearId,
                    'period' => $this->period,
                ],
            ],
        ];
    }
}

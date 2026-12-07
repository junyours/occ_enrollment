<?php

namespace App\Notifications;

/** A teacher left or changed feedback on a student's turned-in work. */
class FeedbackGiven extends SisNotification
{
    public const TYPE = 'classwork.feedback';

    public function __construct(
        private int $submissionId,
        private int $classId,
        private int $assignmentId,
        private string $assignmentTitle,
        private string $className,
        private string $excerpt,
        private ?array $actor,
    ) {}

    public function category(): string
    {
        return 'classes';
    }

    public function databaseType(object $notifiable): string
    {
        return self::TYPE;
    }

    public function subject(): ?array
    {
        return ['type' => 'class_submission', 'id' => $this->submissionId];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => "Feedback on {$this->assignmentTitle} · {$this->className}",
            'body' => $this->excerpt,
            'actor' => $this->actor,
            'link' => [
                'screen' => 'class.assignment',
                'params' => [
                    'class_id' => $this->classId,
                    'assignment_id' => $this->assignmentId,
                ],
            ],
        ];
    }
}

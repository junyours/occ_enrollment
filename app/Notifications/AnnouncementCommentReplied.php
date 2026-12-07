<?php

namespace App\Notifications;

/** Someone replied to the user's comment on a class announcement. */
class AnnouncementCommentReplied extends SisNotification
{
    public function __construct(
        private int $announcementId,
        private int $classId,
        private string $className,
        private string $reply,
        private array $actor,
    ) {}

    public function category(): string
    {
        return 'classes';
    }

    public function databaseType(object $notifiable): string
    {
        return 'announcement.replied';
    }

    public function subject(): ?array
    {
        return ['type' => 'announcement', 'id' => $this->announcementId];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => "New reply · {$this->className}",
            'body' => "{$this->actor['name']}: {$this->reply}",
            'actor' => $this->actor,
            'link' => [
                'screen' => 'class.announcements',
                'params' => [
                    'class_id' => $this->classId,
                    'announcement_id' => $this->announcementId,
                ],
            ],
        ];
    }
}

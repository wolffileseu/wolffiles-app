<?php

namespace App\Enums\BugTracker;

enum TaskType: string
{
    case Bug          = 'bug';
    case Feature      = 'feature';
    case Task         = 'task';
    case Improvement  = 'improvement';
    case Question     = 'question';

    public function label(): string
    {
        return __('site.bug_type_' . $this->value);
    }

    public function icon(): string
    {
        return match($this) {
            self::Bug          => '🐛',
            self::Feature      => '✨',
            self::Task         => '📋',
            self::Improvement  => '⚡',
            self::Question     => '❓',
        };
    }
}

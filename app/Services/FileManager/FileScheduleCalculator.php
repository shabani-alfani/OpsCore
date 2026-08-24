<?php

namespace App\Services\FileManager;

use App\Models\FileTransferSchedule;
use Carbon\CarbonImmutable;
use Cron\CronExpression;

class FileScheduleCalculator
{
    public function destination(FileTransferSchedule $schedule): string
    {
        if (! $schedule->compression_enabled || ! $schedule->archive_name_template) {
            return $schedule->destination_path;
        }
        $name = str_replace(
            ['{date}', '{time}', '{schedule}', '{id}'],
            [now($schedule->timezone)->format('Y-m-d'), now($schedule->timezone)->format('His'), str($schedule->name)->slug('-'), (string) $schedule->id],
            $schedule->archive_name_template,
        );

        return rtrim($schedule->destination_path, '/').'/'.$name;
    }

    public function next(FileTransferSchedule $schedule, ?CarbonImmutable $from = null): ?CarbonImmutable
    {
        if (! $schedule->enabled) {
            return null;
        }
        $from ??= CarbonImmutable::now($schedule->timezone);

        return (match ($schedule->schedule_type) {
            'ONE_TIME' => $schedule->schedule_expression ? CarbonImmutable::parse($schedule->schedule_expression, $schedule->timezone) : $from,
            'HOURLY' => $from->addHour()->startOfHour(),
            'DAILY' => $from->addDay()->startOfDay(),
            'WEEKLY' => $from->addWeek()->startOfWeek(),
            'MONTHLY' => $from->addMonth()->startOfMonth(),
            'CUSTOM_CRON' => CarbonImmutable::instance((new CronExpression((string) $schedule->schedule_expression))->getNextRunDate($from, 0, false, $schedule->timezone)),
            default => null,
        })?->utc();
    }
}

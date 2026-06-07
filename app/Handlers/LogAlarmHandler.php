<?php

namespace App\Handlers;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Opcodes\LogViewer\Facades\LogViewer;
use Saasscaleup\LogAlarm\LogHandler as PackageLogHandler;
use Saasscaleup\LogAlarm\NotificationService;

/**
 * Application-level override of the Laravel Log Alarm handler.
 * Survives composer update; keeps robust level comparison, message casting, and cache timestamp handling.
 */
class LogAlarmHandler extends PackageLogHandler
{
    /**
     * {@inheritdoc}
     * Adds case-insensitive level comparison and trimmed config.
     */
    public function handle(MessageLogged $event): void
    {
        $log_types = array_filter(array_map(function ($type) {
            return strtolower(trim($type));
        }, explode(',', config('log-alarm.log_type'))));

        $eventLevel = is_string($event->level) ? strtolower(trim($event->level)) : $event->level;

        if (! in_array($eventLevel, $log_types, true)) {
            return;
        }

        if ($this->containsSpecificString($event->message)) {
            $this->logError($event);
        }
    }

    /**
     * {@inheritdoc}
     * Ensures message and config string are normalized for comparison.
     */
    protected function containsSpecificString($message): bool
    {
        $message = (string) $message;
        $specificString = trim(config('log-alarm.specific_string', ''));

        return empty($specificString) || strpos($message, $specificString) !== false;
    }

    /**
     * {@inheritdoc}
     * Ensures message is string for stable cache key.
     */
    protected function getLogAlarmMessage(MessageLogged $event): string
    {
        $log_level = $event->level;
        $log_message = (string) $event->message;
        $log_file = 'Unknown file';
        $log_line = 'Unknown line';

        try {
            if (isset($event->context['exception']) && $event->context['exception'] instanceof \Exception) {
                $exception = $event->context['exception'];
                $log_file = $exception->getFile();
                $log_line = $exception->getLine();
            }
        } catch (\Exception $e) {
            // ignore
        }

        return "LOG_LEVEL: {$log_level}\r\nLOG_MESSAGE: {$log_message}\r\nLOG_FILE: {$log_file}\r\nLOG_LINE: {$log_line}";
    }

    /**
     * {@inheritdoc}
     * Handles cache timestamps as Carbon or date strings for reliable count.
     */
    protected function logError(MessageLogged $event): void
    {
        $log_message = $this->getLogAlarmMessage($event);
        $log_alarm_cache_key_enc = md5($log_message);
        $errorLogs = Cache::get($log_alarm_cache_key_enc, []);

        $errorLogs[] = Carbon::now();

        $log_time_frame = config('log-alarm.log_time_frame');
        $log_per_time_frame = config('log-alarm.log_per_time_frame');

        $cutoff = Carbon::now()->subMinutes($log_time_frame);
        $errorLogs = array_filter($errorLogs, function ($timestamp) use ($cutoff) {
            $ts = $timestamp instanceof Carbon ? $timestamp : Carbon::parse($timestamp);

            return $ts >= $cutoff;
        });

        Cache::put($log_alarm_cache_key_enc, $errorLogs, Carbon::now()->addMinutes($log_time_frame));

        if (count($errorLogs) >= $log_per_time_frame) {
            $last_notification_time = Cache::get($this->notification_cache_key.'_'.$log_alarm_cache_key_enc);
            $delay_between_alarms = config('log-alarm.delay_between_alarms');

            if (! $last_notification_time || Carbon::now()->diffInMinutes($last_notification_time) >= $delay_between_alarms) {
                $intro = "The Error was occurred {$log_per_time_frame} times in the last {$log_time_frame} minutes:";
                $customMessage = trim(config('log-alarm.notification_message', ''));
                $message = $intro . "\r\n\r\n";
                if ($customMessage !== '') {
                    $message .= $customMessage . "\r\n\r\n";
                }
                $message .= "--- Error detail ---\r\n" . $log_message;

                $logViewerUrl = $this->getLogViewerUrl($event);
                if ($logViewerUrl !== null) {
                    $message .= "\r\n\r\nLOG_VIEWER_LINK: {$logViewerUrl}";
                }

                NotificationService::send($message);

                Cache::put($this->notification_cache_key.'_'.$log_alarm_cache_key_enc, Carbon::now(), Carbon::now()->addMinutes($delay_between_alarms));
            }
        }
    }

    /**
     * Build the opcodesio/log-viewer URL, preferably linking to the specific log entry.
     * Format: /log-viewer?file=a43be66a-laravel.log&query=log-index%3A12
     */
    protected function getLogViewerUrl(MessageLogged $event): ?string
    {
        if (! config('log-alarm.include_log_viewer_link', true)) {
            return null;
        }

        try {
            $files = LogViewer::getFiles();
            if ($files->isEmpty()) {
                return null;
            }

            // Use the most recently modified file (most likely where the error was written)
            $logFile = $files->sortByDesc(fn ($f) => $f->mtime())->first();

            // Read file only when we need the index; otherwise use base URL (no file I/O)
            $total = 0;
            $pattern = '/^\[\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}/';
            $handle = @fopen($logFile->path, 'r');
            if ($handle) {
                if (flock($handle, LOCK_SH | LOCK_NB)) {
                    while (($line = fgets($handle)) !== false) {
                        if (preg_match($pattern, trim($line))) {
                            $total++;
                        }
                    }
                    flock($handle, LOCK_UN);
                }
                fclose($handle);
            }

            $params = ['file' => $logFile->identifier];

            if ($total > 0) {
                $lastIndex = $total - 1;
                $params['query'] = 'log-index:' . $lastIndex;
            }
         
            $url = route('log-viewer.index', $params);

            $baseUrl = config('log-alarm.log_viewer_base_url');
            if ($baseUrl !== null && $baseUrl !== '') {
                $path = parse_url($url, PHP_URL_PATH) ?? '/log-viewer';
                $query = parse_url($url, PHP_URL_QUERY);
                $url = rtrim($baseUrl, '/') . $path . ($query ? '?' . $query : '');
            }

            return $url;
        } catch (\Throwable $e) {
            return null;
        }
    }
}

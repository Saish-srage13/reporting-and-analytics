<?php

return [

    // enable or disable LOG ALARM
    'enabled' => env('LA_ENABLED', true),

    // log listener for specific log type
    'log_type' => env('LA_LOG_TYPE', 'error'), // also possible: 'error,warning,debug'

    // log time frame - log time frame to listen - in minutes
    'log_time_frame' => (int) env('LA_LOG_TIME_FRAME', 1),

    // log per time frame - How many log to count per time frame until alarm trigger
    'log_per_time_frame' => (int) env('LA_LOG_PER_TIME_FRAME', 5),

    // delay between alarms in minutes - How many minutes to delay between alarms
    'delay_between_alarms' => (int) env('LA_DELAY_BETWEEN_ALARMS', 5),

    // log listener for specific word inside log messages
    'specific_string' => env('LA_SPECIFIC_STRING', ''),

    // notification message for log alarm
    'notification_message' => env('LA_NOTIFICATION_MESSAGE', 'Log Alarm got triggered!'),

    // Slack webhook URL for log alarm (create at: Slack app → Incoming Webhooks → Add to channel)
    'slack_webhook_url' => env('LA_SLACK_WEBHOOK_URL', ''),

    // Discord webhook URL (optional)
    'discord_webhook_url' => env('LA_DISCORD_WEBHOOK_URL', ''),

    // notification email address for log alarm (comma-separated for multiple)
    'notification_email' => env('LA_NOTIFICATION_EMAIL', ''),

    // notification email subject for log alarm
    'notification_email_subject' => env('LA_NOTIFICATION_EMAIL_SUBJECT', 'Log Alarm Notification'),

    // Telegram (optional)
    'telegram_bot_token' => env('LA_TELEGRAM_BOT_TOKEN', ''),
    'telegram_chat_id' => env('LA_TELEGRAM_CHAT_ID', ''),

    // include log viewer link in alarm messages (requires opcodesio/log-viewer)
    'include_log_viewer_link' => env('LA_INCLUDE_LOG_VIEWER_LINK', true),

    // base URL for log viewer links (optional; defaults to config('app.url'))
    'log_viewer_base_url' => env('LA_LOG_VIEWER_BASE_URL', null),
];

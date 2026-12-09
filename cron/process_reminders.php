<?php
/**
 * Cron Task: Process Notifications, Timetable Alarms, and Reminders
 * Run every 1-5 minutes via OS scheduler or Task Scheduler.
 * Usage: php cron/process_reminders.php
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_once __DIR__ . '/../services/ReminderService.php';

echo "[" . date('Y-m-d H:i:s') . "] Starting EduSync Reminder & Alarm Processor...\n";

try {
    // 1. Generate timetable class reminders for today
    $classReminders = ReminderService::generateClassReminders();
    echo " -> Generated {$classReminders} new timetable period reminders.\n";

    // 2. Generate attendance closing alerts
    $closingAlerts = ReminderService::generateAttendanceClosingReminders();
    echo " -> Generated {$closingAlerts} attendance closing alerts.\n";

    // 3. Generate assignment reminders
    $assignmentReminders = ReminderService::generateAssignmentReminders();
    echo " -> Generated {$assignmentReminders} assignment deadline reminders.\n";

    // 4. Process and dispatch due reminders
    $result = ReminderService::processDueReminders();
    echo " -> Processed due reminders: Checked: {$result['checked']}, Dispatched: {$result['dispatched']}, Failed: {$result['failed']}.\n";

    echo "[" . date('Y-m-d H:i:s') . "] Finished successfully.\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

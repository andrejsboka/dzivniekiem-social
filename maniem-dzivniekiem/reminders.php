<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

const REMINDER_NOTE_LIMIT = 120;
const REMINDER_LIMIT = 100;

add_action('init', __NAMESPACE__ . '\\install_reminders', 8);
add_action('admin_post_md_save_reminder', __NAMESPACE__ . '\\save_reminder');
add_action('delete_user', __NAMESPACE__ . '\\remove_user_reminders');
add_action('wpmu_delete_user', __NAMESPACE__ . '\\remove_user_reminders');

function reminders_ready() {
    return (int) get_option('md_reminder_schema', 0) >= 1;
}

function install_reminders() {
    if ((int) get_option('md_reminder_schema', 0) === 2) {
        return;
    }

    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'md_reminder';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        kind varchar(20) NOT NULL,
        due_on date NOT NULL,
        details varchar(120) NOT NULL DEFAULT '',
        completed tinyint(1) unsigned NOT NULL DEFAULT 0,
        emailed_for date DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY user_due (user_id,due_on,id),
        KEY due_mail (due_on,completed,id)
    ) {$charset};");
    if ($wpdb->get_var("SHOW COLUMNS FROM {$table} WHERE Field = 'emailed_for'") === 'emailed_for') {
        update_option('md_reminder_schema', 2);
    }
}

function send_calendar_emails(\DateTimeImmutable $now) {
    if ((int) get_option('md_reminder_schema', 0) < 2) {
        return;
    }
    global $wpdb;
    $table = $wpdb->prefix . 'md_reminder';
    $tomorrow = $now->modify('+1 day');
    $date = $tomorrow->format('Y-m-d');
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id, user_id, kind FROM {$table}
         WHERE due_on = %s AND completed = 0 AND (emailed_for IS NULL OR emailed_for <> due_on)
         ORDER BY id ASC LIMIT 100",
        $date
    ));
    $kinds = reminder_kinds();
    $today = $now->format('Y-m-d');
    $label = wp_date('j. F Y', $tomorrow->getTimestamp(), $now->getTimezone());
    $calendar = home(['md' => 'profile', 'md_section' => 'calendar'], 'aprupes-kalendars');
    foreach ($rows as $event) {
        if (current_datetime()->format('Y-m-d') !== $today) {
            break;
        }
        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET emailed_for = %s
             WHERE id = %d AND due_on = %s AND completed = 0 AND (emailed_for IS NULL OR emailed_for <> due_on)",
            $date, $event->id, $date
        ));
        if ($claimed !== 1) {
            continue;
        }
        $user = get_userdata((int) $event->user_id);
        if (!$user || !is_email($user->user_email) || !get_user_meta($user->ID, MEMBER_META, true)) {
            continue;
        }
        $kind = $kinds[$event->kind] ?? $kinds['other'];
        if (!wp_mail($user->user_email, 'Rīt ieplānots aprūpes darbs — Maniem dzīvniekiem',
            "Rīt ({$label}) tavā aprūpes kalendārā: {$kind}.\n\nAtvērt kalendāru:\n" . $calendar
        )) {
            // Retry failures only while this event is still due tomorrow.
            $wpdb->update($table, ['emailed_for' => null], ['id' => $event->id, 'emailed_for' => $date], ['%s'], ['%d', '%s']);
        }
    }
}

function reminder_kinds() {
    return [
        'vaccination' => 'Vakcinācija',
        'vet_visit' => 'Vizīte pie veterinārārsta',
        'parasites' => 'Aizsardzība pret parazītiem',
        'medication' => 'Zāles',
        'other' => 'Cits aprūpes uzdevums',
    ];
}

function reminder_id($value) {
    return preg_match('/\A[1-9][0-9]{0,17}\z/D', $value) ? (int) $value : 0;
}

function pet_reminders($owner) {
    global $wpdb;
    $reminders = $wpdb->get_results($wpdb->prepare(
        "SELECT id, kind, due_on, details, completed FROM {$wpdb->prefix}md_reminder
         WHERE user_id = %d ORDER BY due_on ASC, id ASC",
        $owner
    ), ARRAY_A);
    return $wpdb->last_error === '' ? $reminders : null;
}

function calendar_url($reminder = 0, $notice = '') {
    $args = ['md' => 'profile'];
    if ($reminder) {
        $args['md_reminder'] = $reminder;
    }
    if ($notice !== '') {
        $args['md_msg'] = $notice;
    }
    return home($args, 'aprupes-kalendars');
}

function redirect_calendar($notice, $reminder = 0) {
    wp_safe_redirect(calendar_url($reminder, $notice), 303, 'Maniem-dzivniekiem');
    exit;
}

function save_reminder() {
    if (!is_member()) {
        redirect_home();
    }
    if (!form_is_valid('md_save_reminder')) {
        redirect_calendar('reminder_form');
    }
    if (!reminders_ready()) {
        redirect_calendar('reminder_failed');
    }

    global $wpdb;
    $table = $wpdb->prefix . 'md_reminder';
    $owner = get_current_user_id();
    $operation = post_value('operation');
    $target = reminder_id(post_value('reminder_id'));
    if (!in_array($operation, ['add', 'edit', 'complete', 'reopen', 'delete'], true)
        || ($operation === 'add' ? post_value('reminder_id') !== '' : !$target)) {
        redirect_calendar('reminder_missing');
    }
    if (!within_rate('reminder:' . $owner, 40, 5 * MINUTE_IN_SECONDS)) {
        redirect_calendar('reminder_wait');
    }

    $where = ['id' => $target, 'user_id' => $owner];
    if ($target && !$wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE id = %d AND user_id = %d",
        $target,
        $owner
    ))) {
        redirect_calendar('reminder_missing');
    }

    if ($operation === 'add' || $operation === 'edit') {
        $kind = post_value('kind');
        $due = post_value('due_on');
        $details = trim(sanitize_text_field(post_value('details')));
        if (!isset(reminder_kinds()[$kind]) || length_of($details) > REMINDER_NOTE_LIMIT
            || !preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/D', $due, $date)
            || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            redirect_calendar('reminder_input', $target);
        }
        $data = ['kind' => $kind, 'due_on' => $due, 'details' => $details];
        if ($operation === 'add') {
            $count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $owner));
            if ($count === null) {
                redirect_calendar('reminder_failed');
            }
            if ((int) $count >= REMINDER_LIMIT) {
                redirect_calendar('reminder_limit');
            }
            $result = $wpdb->insert($table, $data + ['user_id' => $owner], ['%s', '%s', '%s', '%d']);
        } else {
            $result = $wpdb->update($table, $data, $where, ['%s', '%s', '%s'], ['%d', '%d']);
        }
        redirect_calendar($result === false ? 'reminder_failed' : 'reminder_saved', $result === false ? $target : 0);
    }

    if ($operation === 'delete') {
        $result = $wpdb->delete($table, $where, ['%d', '%d']);
        redirect_calendar($result === false ? 'reminder_failed' : 'reminder_deleted');
    }

    $completed = $operation === 'complete';
    $result = $wpdb->update($table, ['completed' => (int) $completed], $where, ['%d'], ['%d', '%d']);
    $notice = $completed ? 'reminder_completed' : 'reminder_reopened';
    redirect_calendar($result === false ? 'reminder_failed' : $notice);
}

function remove_user_reminders($owner) {
    if (reminders_ready()) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'md_reminder', ['user_id' => (int) $owner], ['%d']);
    }
}

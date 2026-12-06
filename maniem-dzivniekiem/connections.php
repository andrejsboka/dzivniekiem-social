<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

add_action('init', __NAMESPACE__ . '\install_connections', 8);
add_action('admin_post_md_invite_pet', __NAMESPACE__ . '\invite_pet');
add_action('admin_post_md_answer_invite', __NAMESPACE__ . '\answer_invite');
add_action('admin_post_md_unlink_pet', __NAMESPACE__ . '\unlink_pet');
add_action('delete_user', __NAMESPACE__ . '\remove_user_connections');
add_action('wpmu_delete_user', __NAMESPACE__ . '\remove_user_connections');

function connections_ready() {
    return (int) get_option('md_connection_schema', 0) === 1;
}

function install_connections() {
    if (connections_ready()) {
        return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'md_connection';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        pet_a bigint(20) unsigned NOT NULL,
        pet_b bigint(20) unsigned NOT NULL,
        sender_id bigint(20) unsigned NOT NULL,
        recipient_id bigint(20) unsigned NOT NULL,
        friend_group varchar(20) NOT NULL,
        status varchar(12) NOT NULL,
        updated_at bigint(20) unsigned NOT NULL,
        mail_queued tinyint(1) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (pet_a,pet_b),
        KEY sender_status (sender_id,status,updated_at),
        KEY recipient_status (recipient_id,status,updated_at),
        KEY queued_mail (mail_queued,status,updated_at)
    ) {$charset};");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        update_option('md_connection_schema', 1);
    }
}

function connection_between($one, $other) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare(
        "SELECT sender_id, recipient_id, friend_group, status FROM {$wpdb->prefix}md_connection WHERE pet_a = %d AND pet_b = %d",
        min($one, $other), max($one, $other)
    ));
}

function accepted_connections($owner) {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT CASE WHEN sender_id = %d THEN recipient_id ELSE sender_id END AS pet_id, friend_group
         FROM {$wpdb->prefix}md_connection WHERE status = 'accepted' AND (sender_id = %d OR recipient_id = %d)
         ORDER BY pet_id DESC",
        $owner, $owner, $owner
    ), ARRAY_A);
    return $wpdb->last_error === '' ? $rows : null;
}

function incoming_invites($recipient, $page) {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT sender_id, friend_group FROM {$wpdb->prefix}md_connection WHERE recipient_id = %d AND status = 'pending'
         ORDER BY updated_at DESC, sender_id DESC LIMIT %d OFFSET %d",
        $recipient, PAGE_SIZE, ($page - 1) * PAGE_SIZE
    ));
    return $wpdb->last_error === '' ? $rows : null;
}

function incoming_invite_count($recipient) {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}md_connection WHERE recipient_id = %d AND status = 'pending'",
        $recipient
    ));
}

function invitation_url($page = 1) {
    $args = ['md' => 'invitations'];
    if ($page > 1) {
        $args['md_page'] = $page;
    }
    return home($args, 'ielugumi');
}

function connection_target($action) {
    if (!is_member()) {
        redirect_home('login');
    }
    if (!form_is_valid($action)) {
        redirect_home('invitations', 'connection_form', 'ielugumi');
    }
    $raw = post_value('pet_id');
    $target = preg_match('/\A[1-9][0-9]{0,17}\z/D', $raw) ? (int) $raw : 0;
    if (!connections_ready() || !$target || $target === get_current_user_id()) {
        redirect_home('invitations', 'connection_unavailable', 'ielugumi');
    }
    return $target;
}

function invite_pet() {
    $recipient = connection_target('md_invite_pet');
    $sender = get_current_user_id();
    $group = friend_group_key(post_value('friend_group'));
    if (!public_pet_profile($recipient)) {
        redirect_home('invitations', 'connection_unavailable', 'ielugumi');
    }
    if ($group === '') {
        redirect_friend('connection_group', $recipient, 'profile', '');
    }
    if ($group === 'family' && !can_group_as_family($sender, $recipient)) {
        redirect_friend('connection_family_species', $recipient, 'profile', '');
    }
    if (!within_rate('invite:' . $sender, 12, HOUR_IN_SECONDS, false)) {
        redirect_friend('connection_wait', $recipient, 'profile', '');
    }

    global $wpdb;
    $table = $wpdb->prefix . 'md_connection';
    $a = min($sender, $recipient);
    $b = max($sender, $recipient);
    $now = time();
    $created = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$table} (pet_a, pet_b, sender_id, recipient_id, friend_group, status, updated_at, mail_queued)
         VALUES (%d, %d, %d, %d, %s, 'pending', %d, 1)",
        $a, $b, $sender, $recipient, $group, $now
    ));
    if ($created === 0) {
        $created = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET sender_id = %d, recipient_id = %d, friend_group = %s, status = 'pending', updated_at = %d, mail_queued = 1
             WHERE pet_a = %d AND pet_b = %d AND status IN ('declined','removed') AND updated_at <= %d",
            $sender, $recipient, $group, $now, $a, $b, $now - DAY_IN_SECONDS
        ));
    }
    if ($created !== 1) {
        redirect_friend($created === false ? 'connection_failed' : 'connection_exists', $recipient, 'profile', '');
    }
    $sent = send_invitation_email($sender, $recipient);
    redirect_friend($sent ? 'connection_sent' : 'connection_queued', $recipient, 'profile', '');
}

function answer_invite() {
    $sender = connection_target('md_answer_invite');
    $recipient = get_current_user_id();
    $answer = post_value('answer');
    if (!in_array($answer, ['accepted', 'declined'], true) || !get_user_meta($sender, MEMBER_META, true)) {
        redirect_home('invitations', 'connection_unavailable', 'ielugumi');
    }
    if ($answer === 'accepted') {
        $invite = connection_between($sender, $recipient);
        if ($invite && (int) $invite->sender_id === $sender && $invite->status === 'pending'
            && $invite->friend_group === 'family' && !can_group_as_family($sender, $recipient)) {
            redirect_home('invitations', 'connection_family_species', 'ielugumi');
        }
    }
    global $wpdb;
    $result = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->prefix}md_connection SET status = %s, mail_queued = 0, updated_at = %d
         WHERE sender_id = %d AND recipient_id = %d AND status = 'pending'",
        $answer, time(), $sender, $recipient
    ));
    $notice = $result === 1 ? 'connection_' . $answer : ($result === false ? 'connection_failed' : 'connection_unavailable');
    redirect_home('invitations', $notice, 'ielugumi');
}

function unlink_pet() {
    $other = connection_target('md_unlink_pet');
    $owner = get_current_user_id();
    $group = friend_group_key(post_value('md_group'));
    $connection = connection_between($owner, $other);
    if (!$connection || $connection->status !== 'accepted') {
        redirect_friend('connection_unavailable', $other, 'list', $group);
    }
    global $wpdb;
    // Remove any older circle entries so they cannot reappear after unlinking.
    $cleared = $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->prefix}md_friend WHERE (owner_id = %d AND pet_id = %d) OR (owner_id = %d AND pet_id = %d)",
        $owner, $other, $other, $owner
    ));
    $result = $cleared === false ? false : $wpdb->update($wpdb->prefix . 'md_connection',
        ['status' => 'removed', 'updated_at' => time()],
        ['pet_a' => min($owner, $other), 'pet_b' => max($owner, $other), 'status' => 'accepted'],
        ['%s', '%d'], ['%d', '%d', '%s']
    );
    redirect_friend($result === false ? 'connection_failed' : 'connection_removed', $other, 'list', $group);
}

function send_invitation_email($sender, $recipient) {
    global $wpdb;
    $table = $wpdb->prefix . 'md_connection';
    $invite = connection_between($sender, $recipient);
    $user = get_userdata($recipient);
    if (!$invite || (int) $invite->sender_id !== (int) $sender || !$user || !is_email($user->user_email)
        || !get_user_meta($recipient, MEMBER_META, true) || !get_user_meta($sender, MEMBER_META, true)) {
        return false;
    }
    $claimed = $wpdb->query($wpdb->prepare(
        "UPDATE {$table} SET mail_queued = 0 WHERE sender_id = %d AND recipient_id = %d AND status = 'pending' AND mail_queued = 1",
        $sender, $recipient
    ));
    if ($claimed !== 1) {
        return $claimed === 0;
    }
    $name = sanitize_text_field(get_the_author_meta('display_name', $sender)) ?: 'Mājdzīvnieks';
    $group = friend_groups()[$invite->friend_group];
    $sent = wp_mail($user->user_email, 'Jauns ielūgums — Maniem dzīvniekiem',
        "Mīlulis „{$name}” aicina pievienoties grupai „{$group}”.\n\nLai atbildētu, ienāc savā profilā:\n" . invitation_url()
    );
    if (!$sent) {
        $wpdb->update($table, ['mail_queued' => 1],
            ['sender_id' => $sender, 'recipient_id' => $recipient, 'status' => 'pending'], ['%d'], ['%d', '%d', '%s']
        );
    }
    return $sent;
}

function retry_invitation_emails() {
    if (!connections_ready()) {
        return;
    }
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT sender_id, recipient_id FROM {$wpdb->prefix}md_connection
         WHERE mail_queued = 1 AND status = 'pending' AND updated_at >= %d ORDER BY updated_at ASC LIMIT 25",
        time() - DAY_IN_SECONDS
    ));
    foreach ($rows as $invite) {
        send_invitation_email((int) $invite->sender_id, (int) $invite->recipient_id);
    }
}

function remove_user_connections($id) {
    if (connections_ready()) {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}md_connection WHERE sender_id = %d OR recipient_id = %d", $id, $id
        ));
    }
}

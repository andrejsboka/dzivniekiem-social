<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

add_action('init', __NAMESPACE__ . '\\install_paws', 8);
add_action('admin_post_md_set_paw', __NAMESPACE__ . '\\set_paw');
add_action('deleted_post', __NAMESPACE__ . '\\remove_post_paws', 10, 2);
add_action('delete_user', __NAMESPACE__ . '\\remove_user_paws');
add_action('wpmu_delete_user', __NAMESPACE__ . '\\remove_user_paws');

function paws_ready() {
    return (int) get_option('md_paw_schema', 0) === 1;
}

function install_paws() {
    if (paws_ready()) {
        return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'md_paw';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        post_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        PRIMARY KEY  (post_id,user_id),
        KEY user_id (user_id)
    ) {$charset};");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        update_option('md_paw_schema', 1);
    }
}

function paw_states(array $ids, $viewer) {
    if (!$ids || !paws_ready()) {
        return [];
    }
    global $wpdb;
    $table = $wpdb->prefix . 'md_paw';
    $slots = implode(',', array_fill(0, count($ids), '%d'));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT post_id, COUNT(*) AS quantity, MAX(CASE WHEN user_id = %d THEN 1 ELSE 0 END) AS pressed
         FROM {$table} WHERE post_id IN ({$slots}) GROUP BY post_id",
        array_merge([(int) $viewer], $ids)
    ));
    $states = [];
    foreach ((array) $rows as $row) {
        $states[(int) $row->post_id] = ['count' => (int) $row->quantity, 'pressed' => (bool) $row->pressed];
    }
    return $states;
}

function empty_paw_state() {
    return ['count' => 0, 'pressed' => false];
}

function set_paw() {
    if (!is_member() || !form_is_valid('md_set_paw')) {
        paw_response(null, 'form', [], 403);
    }
    $post_id = post_value('post_id');
    $desired = post_value('pressed');
    $note = preg_match('/\A[1-9][0-9]{0,17}\z/D', $post_id) ? get_post((int) $post_id) : null;
    $viewer = get_current_user_id();
    if (!$note || $note->post_type !== POST_TYPE || $note->post_status !== 'publish'
        || !in_array($desired, ['1', '0'], true)) {
        paw_response(null, 'paw_unavailable', [], 403);
    }
    if (!paws_ready()) {
        paw_response($note, 'failed', [], 503);
    }
    if (!within_rate('paw:' . $viewer, 80, 5 * MINUTE_IN_SECONDS)) {
        paw_response($note, 'wait', [], 429);
    }
    global $wpdb;
    $table = $wpdb->prefix . 'md_paw';
    $id = (int) $note->ID;
    if ($desired === '1') {
        $changed = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$table} (post_id, user_id) VALUES (%d, %d)", $id, $viewer));
    } else {
        $changed = $wpdb->delete($table, ['post_id' => $id, 'user_id' => $viewer], ['%d', '%d']);
    }
    if ($changed === false) {
        paw_response($note, 'failed', [], 503);
    }
    paw_response($note, '', paw_states([$id], $viewer)[$id] ?? empty_paw_state(), 200);
}

function paw_response($note, $code, array $state, $status) {
    if (post_value('response') === 'json') {
        if ($code !== '') {
            wp_send_json_error(['message' => notice_text($code)], $status);
        }
        wp_send_json_success($state);
    }

    $args = $code === '' ? [] : ['md_msg' => $code];
    $page = max(1, min(10000, absint(post_value('md_page'))));
    if ($page > 1) {
        $args['md_page'] = $page;
    }
    $from = post_value('from');
    if ($from === 'discussion' && note_has_discussion($note)) {
        redirect_discussion((int) $note->ID, $code);
    }
    if ($from === 'mine') {
        $args['md'] = 'mine';
    } elseif ($from === 'friends') {
        $args['md'] = 'friends';
        $group = friend_group_key(post_value('md_group'));
        if ($group !== '') {
            $args['md_group'] = $group;
        }
    } elseif ($from === 'profile' && $note && public_pet_profile((int) $note->post_author)) {
        $args['md_pet'] = (int) $note->post_author;
    }
    wp_safe_redirect(home($args, $note ? 'md-note-' . (int) $note->ID : ($from === 'friends' ? 'draugu-loks' : 'siena')), 303, 'Maniem-dzivniekiem');
    exit;
}

function remove_post_paws($id, $post) {
    if ($post->post_type === POST_TYPE && paws_ready()) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'md_paw', ['post_id' => (int) $id], ['%d']);
    }
}

function remove_user_paws($id) {
    if (paws_ready()) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'md_paw', ['user_id' => (int) $id], ['%d']);
    }
}

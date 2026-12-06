<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

const COMMENT_LIMIT = 500;
const COMMENT_PAGE_SIZE = 20;

add_action('init', __NAMESPACE__ . '\\install_comments', 8);
add_action('admin_post_md_write_comment', __NAMESPACE__ . '\\write_comment');
add_action('admin_post_nopriv_md_write_comment', static function () {
    $id = discussion_id(post_value('post_id'));
    redirect_login($id ? 'discussion:' . $id : '', 'form');
});
add_action('admin_post_md_delete_comment', __NAMESPACE__ . '\\delete_comment');
add_action('deleted_post', __NAMESPACE__ . '\\remove_post_comments', 10, 2);
add_action('delete_user', __NAMESPACE__ . '\\remove_user_comments');
add_action('wpmu_delete_user', __NAMESPACE__ . '\\remove_user_comments');

function comments_ready() {
    return (int) get_option('md_comment_schema', 0) === 1;
}

function install_comments() {
    if (comments_ready()) {
        return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'md_note_comment';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        post_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        body text NOT NULL,
        created_at datetime NOT NULL,
        request_id char(32) NOT NULL,
        PRIMARY KEY  (id),
        KEY post_id (post_id,id),
        UNIQUE KEY user_request (user_id,request_id)
    ) {$charset};");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        update_option('md_comment_schema', 1);
    }
}

function discussion_id($value) {
    return preg_match('/\A[1-9][0-9]{0,17}\z/D', $value) ? (int) $value : 0;
}

function discussion_login_id($value) {
    return strpos($value, 'discussion:') === 0 ? discussion_id(substr($value, 11)) : 0;
}

function note_has_discussion($post) {
    return $post && $post->post_type === POST_TYPE && $post->post_status === 'publish' && $post->post_password === '';
}

function discussion_url($id, array $args = [], $anchor = 'komentari') {
    return home(['md' => 'discussion', 'md_note' => $id] + $args, $anchor);
}

function redirect_discussion($id, $notice = '', $receipt = '') {
    $args = array_filter(['md_msg' => $notice, 'md_draft' => $receipt], 'strlen');
    wp_safe_redirect(discussion_url($id, $args), 303, 'Maniem-dzivniekiem');
    exit;
}

function comment_counts(array $ids) {
    if (!$ids || !comments_ready()) {
        return [];
    }
    global $wpdb;
    $table = $wpdb->prefix . 'md_note_comment';
    $slots = implode(',', array_fill(0, count($ids), '%d'));
    return $wpdb->get_results($wpdb->prepare(
        "SELECT post_id, COUNT(*) AS quantity FROM {$table} WHERE post_id IN ({$slots}) GROUP BY post_id", $ids
    ), OBJECT_K);
}

function read_comments($id, $before = 0) {
    global $wpdb;
    $table = $wpdb->prefix . 'md_note_comment';
    $cursor = $before ? $wpdb->prepare('AND id < %d', $before) : '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id, user_id, body, created_at FROM {$table} WHERE post_id = %d {$cursor}
         ORDER BY id DESC LIMIT %d", $id, COMMENT_PAGE_SIZE + 1
    ));
    if ($rows) {
        cache_users(array_unique(array_map('intval', wp_list_pluck($rows, 'user_id'))));
    }
    return $rows ?: [];
}

function write_comment() {
    $id = discussion_id(post_value('post_id'));
    if (!is_member() || !form_is_valid('md_write_comment_' . $id)) {
        redirect_discussion($id, 'form');
    }
    if (!$id || !note_has_discussion(get_post($id))) {
        redirect_discussion($id, 'comment_unavailable');
    }
    if (!comments_ready()) {
        redirect_discussion($id, 'failed');
    }
    $input = str_replace(["\r\n", "\r"], "\n", post_value('comment'));
    $request = draft_token(post_value('comment_request'));
    if ($request === '' || strlen($input) > COMMENT_LIMIT * 4 || length_of($input) > COMMENT_LIMIT) {
        redirect_discussion($id, 'comment_input');
    }
    $body = trim(sanitize_textarea_field($input));
    if ($body === '') {
        redirect_discussion($id, 'comment_input');
    }

    $viewer = get_current_user_id();
    $receipt = draft_token(post_value('md_draft'));
    global $wpdb;
    $table = $wpdb->prefix . 'md_note_comment';
    $existing = $wpdb->prepare("SELECT post_id FROM {$table} WHERE user_id = %d AND request_id = %s", $viewer, $request);
    if ((int) $wpdb->get_var($existing) === $id) {
        redirect_discussion($id, 'comment_saved', $receipt);
    }
    if (!within_rate('comment:' . $viewer, 15, 10 * MINUTE_IN_SECONDS, false)) {
        redirect_discussion($id, 'wait');
    }
    $inserted = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$table} (post_id, user_id, body, created_at, request_id)
         SELECT ID, %d, %s, %s, %s FROM {$wpdb->posts}
         WHERE ID = %d AND post_type = %s AND post_status = 'publish' AND post_password = ''",
        $viewer, $body, current_time('mysql', true), $request, $id, POST_TYPE
    ));
    if ($inserted !== 1 && (int) $wpdb->get_var($existing) !== $id) {
        redirect_discussion($id, 'failed');
    }
    redirect_discussion($id, 'comment_saved', $receipt);
}

function can_delete_comment($author) {
    return get_current_user_id() === (int) $author || current_user_can('moderate_comments');
}

function delete_comment() {
    $id = discussion_id(post_value('post_id'));
    $comment = discussion_id(post_value('comment_id'));
    if ((!is_member() && !current_user_can('moderate_comments')) || !$comment || !form_is_valid('md_delete_comment_' . $comment)) {
        redirect_discussion($id, 'form');
    }
    if (!$id || !note_has_discussion(get_post($id)) || !comments_ready()) {
        redirect_discussion($id, 'comment_unavailable');
    }
    global $wpdb;
    $table = $wpdb->prefix . 'md_note_comment';
    $author = $wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$table} WHERE id = %d AND post_id = %d", $comment, $id));
    if (!$author || !can_delete_comment($author)) {
        redirect_discussion($id, 'comment_unavailable');
    }
    $deleted = $wpdb->delete($table, ['id' => $comment, 'post_id' => $id], ['%d', '%d']);
    redirect_discussion($id, $deleted === false ? 'failed' : 'comment_deleted');
}

function remove_post_comments($id, $post) {
    if ($post->post_type === POST_TYPE && comments_ready()) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'md_note_comment', ['post_id' => (int) $id], ['%d']);
    }
}

function remove_user_comments($id) {
    if (comments_ready()) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'md_note_comment', ['user_id' => (int) $id], ['%d']);
    }
}

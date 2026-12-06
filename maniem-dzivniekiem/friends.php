<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

add_action('init', __NAMESPACE__ . '\\install_friends', 8);
add_action('admin_post_md_save_friend', __NAMESPACE__ . '\\save_friend');
add_action('delete_user', __NAMESPACE__ . '\\remove_user_friends');
add_action('wpmu_delete_user', __NAMESPACE__ . '\\remove_user_friends');

function friends_ready() {
    return (int) get_option('md_friend_schema', 0) === 1;
}

function install_friends() {
    if (friends_ready()) {
        return;
    }

    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'md_friend';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        owner_id bigint(20) unsigned NOT NULL,
        pet_id bigint(20) unsigned NOT NULL,
        friend_group varchar(20) NOT NULL,
        PRIMARY KEY  (owner_id,pet_id),
        KEY pet_id (pet_id)
    ) {$charset};");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        update_option('md_friend_schema', 1);
    }
}

function friend_groups() {
    return ['neighbors' => 'Kaimiņi', 'family' => 'Radinieki', 'friends' => 'Draugi'];
}

function friend_group_key($value) {
    return isset(friend_groups()[$value]) ? $value : '';
}

function friends_url($group = '', $page = 1, $notice = '') {
    $args = ['md' => 'friends'];
    if (friend_group_key($group) !== '') {
        $args['md_group'] = $group;
    }
    if ($page > 1) {
        $args['md_page'] = $page;
    }
    if ($notice !== '') {
        $args['md_msg'] = $notice;
    }
    return home($args, 'draugu-loks');
}

function pet_friends($owner) {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT pet_id, friend_group FROM {$wpdb->prefix}md_friend WHERE owner_id = %d ORDER BY pet_id DESC", $owner
    ), ARRAY_A);
    if ($wpdb->last_error !== '') {
        return null;
    }
    $connections = connections_ready() ? accepted_connections($owner) : [];
    if ($connections === null) {
        return null;
    }
    $circle = [];
    foreach ($rows as $row) {
        $circle[(int) $row['pet_id']] = $row + ['mutual' => false];
    }
    foreach ($connections as $row) {
        $circle[(int) $row['pet_id']] = $row + ['mutual' => true];
    }
    krsort($circle, SORT_NUMERIC);
    return array_values($circle);
}

function redirect_friend($code, $target, $from, $group) {
    $url = $from === 'profile' && $target && public_pet_profile($target)
        ? add_query_arg('md_msg', $code, pet_profile_url($target)) . '#md-add-friend'
        : friends_url($group, 1, $code);
    wp_safe_redirect($url, 303, 'Maniem-dzivniekiem');
    exit;
}

function save_friend() {
    if (!is_member()) {
        redirect_home('login');
    }
    $owner = get_current_user_id();
    $input = post_value('pet_id');
    $target = preg_match('/\A[1-9][0-9]{0,17}\z/D', $input) ? (int) $input : 0;
    $from = post_value('friend_from');
    $return_group = friend_group_key(post_value('md_group'));
    if (!form_is_valid('md_save_friend')) {
        redirect_friend('friend_form', $target, $from, $return_group);
    }
    if (!friends_ready()) {
        redirect_friend('friend_failed', $target, $from, $return_group);
    }
    $operation = post_value('friend_operation');
    if (!$target || $target === $owner || !in_array($operation, ['save', 'remove'], true)
        || ($operation === 'save' && !public_pet_profile($target))) {
        redirect_friend('friend_unavailable', 0, 'list', $return_group);
    }
    if (!within_rate('friends:' . $owner, 80, 5 * MINUTE_IN_SECONDS)) {
        redirect_friend('friend_wait', $target, $from, $return_group);
    }
    global $wpdb;
    $table = $wpdb->prefix . 'md_friend';
    if ($operation === 'remove') {
        $result = $wpdb->delete($table, ['owner_id' => $owner, 'pet_id' => $target], ['%d', '%d']);
        redirect_friend($result === false ? 'friend_failed' : 'friend_removed', $target, $from, $return_group);
    }
    $group = friend_group_key(post_value('friend_group'));
    if ($group === '') {
        redirect_friend('friend_group', $target, $from, $return_group);
    }
    if ($group === 'family' && !can_group_as_family($owner, $target)) {
        redirect_friend('connection_family_species', $target, $from, $return_group);
    }
    $result = $wpdb->update($table, ['friend_group' => $group],
        ['owner_id' => $owner, 'pet_id' => $target],
        ['%s'], ['%d', '%d']
    );
    if ($result === 0 && !$wpdb->get_var($wpdb->prepare(
        "SELECT pet_id FROM {$table} WHERE owner_id = %d AND pet_id = %d", $owner, $target
    ))) {
        redirect_friend('friend_unavailable', 0, 'list', $return_group);
    }
    redirect_friend($result === false ? 'friend_failed' : 'friend_saved', $target, $from, $return_group);
}

function remove_user_friends($id) {
    if (friends_ready()) {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}md_friend WHERE owner_id = %d OR pet_id = %d", $id, $id
        ));
    }
}

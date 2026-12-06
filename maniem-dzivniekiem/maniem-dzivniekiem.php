<?php
/**
 * Plugin Name: Maniem dzīvniekiem
 * Description: Mājdzīvnieku kopienas siena, mīluļu profili, personiskie ieraksti un aprūpes kalendārs.
 * Version: 0.9.1
 * Requires PHP: 7.4
 * Requires at least: 6.4
 */

namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

const VERSION = '0.9.1';
const POST_TYPE = 'md_pet_note';
const MEMBER_META = '_md_pet_member';
const FIRST_PROFILE_META = '_md_first_profile';
const SESSION_COOKIE = 'md_form_session';
const SIGNUP_TTL = 45 * MINUTE_IN_SECONDS;
const RESEND_DELAY = 5 * MINUTE_IN_SECONDS;
const NOTE_LIMIT = 1000;
const NOTE_SOCIAL_META = '_md_note_social';
const PAGE_SIZE = 12;

require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/avatar.php';
require_once __DIR__ . '/social-card.php';
require_once __DIR__ . '/paws.php';
require_once __DIR__ . '/comments.php';
require_once __DIR__ . '/reminders.php';
require_once __DIR__ . '/friends.php';
require_once __DIR__ . '/connections.php';

add_action('init', __NAMESPACE__ . '\\schedule_community_mail', 9);
add_action('md_send_community_mail', __NAMESPACE__ . '\\deliver_community_mail');

register_activation_hook(__FILE__, __NAMESPACE__ . '\\install');
register_deactivation_hook(__FILE__, __NAMESPACE__ . '\\deactivate');
add_action('init', __NAMESPACE__ . '\\register_note_type');
add_action('md_expire_pending_signups', __NAMESPACE__ . '\\cleanup');
add_action('template_redirect', __NAMESPACE__ . '\\prepare_front_page', 0);
add_filter('template_include', __NAMESPACE__ . '\\front_page_template', 100);
add_filter('show_admin_bar', static function ($show) {
    return is_member() && !current_user_can('edit_posts') ? false : $show;
});
add_action('admin_init', static function () {
    if (is_member() && !current_user_can('edit_posts') && !wp_doing_ajax()
        && ($GLOBALS['pagenow'] ?? '') !== 'admin-post.php') {
        redirect_home();
    }
});
add_action('wp_enqueue_scripts', static function () {
    if (is_front_page() && !is_feed()) {
        wp_enqueue_style('md-community', plugins_url('assets/siena.css', __FILE__), [], VERSION);
        $drafts = [];
        if (is_member()) {
            wp_enqueue_script('md-drafts', plugins_url('assets/drafts.js', __FILE__), [], VERSION, true);
            $drafts = ['md-drafts'];
        }
        wp_enqueue_script('md-community', plugins_url('assets/community.js', __FILE__), $drafts, VERSION, true);
        if (query_value('md') === 'profile') {
            wp_enqueue_script('md-profile', plugins_url('assets/profile.js', __FILE__), $drafts, VERSION, true);
        }
    }
});
add_filter('pre_get_document_title', static function ($title) {
    return is_front_page() && !is_feed() ? 'Maniem dzīvniekiem — Kopienas siena' : $title;
});

foreach (['md_request_signup' => 'request_signup', 'md_complete_signup' => 'complete_signup', 'md_login' => 'login'] as $action => $handler) {
    add_action('admin_post_nopriv_' . $action, __NAMESPACE__ . '\\' . $handler);
}
add_action('admin_post_md_write_note', __NAMESPACE__ . '\\write_note');
add_action('admin_post_nopriv_md_write_note', static function () {
    redirect_login('', 'form');
});
add_action('admin_post_nopriv_md_save_profile', static function () {
    redirect_login('profile', 'form');
});

function install() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $signup = $wpdb->prefix . 'md_signup';
    $rate = $wpdb->prefix . 'md_rate';
    dbDelta("CREATE TABLE {$signup} (
        email_key char(64) NOT NULL,
        email varchar(100) NOT NULL,
        token_hash char(64) NOT NULL,
        sent_at bigint unsigned NOT NULL,
        expires_at bigint unsigned NOT NULL,
        claimed_at bigint unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (email_key),
        UNIQUE KEY token_hash (token_hash),
        KEY expires_at (expires_at)
    ) {$charset};");
    dbDelta("CREATE TABLE {$rate} (
        rate_key char(64) NOT NULL,
        attempts int unsigned NOT NULL DEFAULT 1,
        expires_at bigint unsigned NOT NULL,
        PRIMARY KEY  (rate_key),
        KEY expires_at (expires_at)
    ) {$charset};");
    if (!wp_next_scheduled('md_expire_pending_signups')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'md_expire_pending_signups');
    }
}

function deactivate() {
    wp_clear_scheduled_hook('md_expire_pending_signups');
    wp_clear_scheduled_hook('md_send_community_mail');
}

function schedule_community_mail() {
    if (!wp_next_scheduled('md_send_community_mail')) {
        wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', 'md_send_community_mail');
    }
}

function deliver_community_mail() {
    send_calendar_emails(current_datetime());
    retry_invitation_emails();
}

function cleanup() {
    global $wpdb;
    $now = time();
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}md_signup WHERE expires_at < %d", $now));
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}md_rate WHERE expires_at < %d", $now));
}

function register_note_type() {
    register_post_type(POST_TYPE, [
        'labels' => ['name' => 'Sienas ieraksti', 'singular_name' => 'Sienas ieraksts'],
        'public' => false,
        'publicly_queryable' => false,
        'exclude_from_search' => true,
        'show_ui' => true,
        'show_in_rest' => false,
        'map_meta_cap' => true,
        'capability_type' => 'post',
        'menu_icon' => 'dashicons-format-status',
        'supports' => ['title', 'editor', 'author'],
        'rewrite' => false,
        'query_var' => false,
    ]);
}

function prepare_front_page() {
    if (!is_front_page() || is_feed()) {
        return;
    }
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    if (query_value('md') !== '') {
        header('X-Robots-Tag: noindex, nofollow');
        remove_action('wp_head', 'rel_canonical');
    }
    if (!isset($_GET['md_pet']) && !is_user_logged_in()) {
        $view = query_value('md');
        if ($view === 'invitations' || $view === 'profile') {
            $destination = $view === 'profile' && query_value('md_section') === 'calendar' ? 'calendar' : $view;
            redirect_login($destination);
        }
        if ($view === 'friends') {
            redirect_home('login');
        }
    }
    if (!is_user_logged_in() && guest_session() === '') {
        $value = bin2hex(random_bytes(24));
        setcookie(SESSION_COOKIE, $value, [
            'expires' => time() + DAY_IN_SECONDS,
            'path' => COOKIEPATH ?: '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[SESSION_COOKIE] = $value;
    }
}

function front_page_template($template) {
    return is_front_page() && !is_feed() ? __DIR__ . '/siena.php' : $template;
}

function is_member() {
    return is_user_logged_in() && (bool) get_user_meta(get_current_user_id(), MEMBER_META, true);
}

function request_value(array $source, $name) {
    return isset($source[$name]) && is_string($source[$name]) ? wp_unslash($source[$name]) : '';
}

function query_value($name) {
    return request_value($_GET, $name);
}

function post_value($name) {
    return request_value($_POST, $name);
}

function guest_session() {
    $value = request_value($_COOKIE, SESSION_COOKIE);
    return preg_match('/\A[0-9a-f]{48}\z/D', $value) ? $value : '';
}

function form_action($action) {
    return is_user_logged_in() ? $action : $action . '_' . guest_session();
}

function form_fields($action, $nonce_action = '') {
    printf('<input type="hidden" name="action" value="%s">', esc_attr($action));
    wp_nonce_field(form_action($nonce_action ?: $action), '_md_nonce', false);
}

function form_is_valid($action) {
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && (is_user_logged_in() || guest_session() !== '')
        && wp_verify_nonce(post_value('_md_nonce'), form_action($action));
}

function home(array $args = [], $anchor = '') {
    $url = $args ? add_query_arg($args, home_url('/')) : home_url('/');
    return $url . ($anchor === '' ? '' : '#' . $anchor);
}

function draft_token($value) {
    return preg_match('/\A[0-9a-f]{32}\z/D', $value) ? $value : '';
}

function draft_controls() {
    ?>
    <input type="hidden" name="md_draft" value="">
    <div class="md-draft-status" data-md-draft-status hidden>
        <small role="status" data-md-draft-message></small>
        <button type="button" class="md-text-link" data-md-draft-discard>Dzēst melnrakstu</button>
    </div>
    <?php
}

function redirect_home($view = '', $notice = '', $anchor = 'pievienoties', $token = '', $draft_saved = false) {
    $args = array_filter(['md' => $view, 'md_msg' => $notice, 'k' => $token], 'strlen');
    if ($draft_saved && ($receipt = draft_token(post_value('md_draft'))) !== '') {
        $args['md_draft'] = $receipt;
    }
    wp_safe_redirect(home($args, $anchor), 303, 'Maniem-dzivniekiem');
    exit;
}

function within_rate($scope, $limit, $window, $by_address = true) {
    global $wpdb;
    $now = time();
    $bucket = intdiv($now, $window);
    $address = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
    $key = hash_hmac('sha256', $scope . ':' . $bucket . ':' . ($by_address ? $address : ''), wp_salt('nonce'));
    $table = $wpdb->prefix . 'md_rate';
    $result = $wpdb->query($wpdb->prepare(
        "INSERT INTO {$table} (rate_key, attempts, expires_at) VALUES (%s, 1, %d)
         ON DUPLICATE KEY UPDATE attempts = attempts + 1",
        $key, ($bucket + 1) * $window
    ));
    if ($result === false) {
        return false;
    }
    return (int) $wpdb->get_var($wpdb->prepare("SELECT attempts FROM {$table} WHERE rate_key = %s", $key)) <= $limit;
}

function request_signup() {
    global $wpdb;
    if (!form_is_valid('md_request_signup')) {
        redirect_home('register', 'form');
    }
    if (post_value('website') !== '') {
        redirect_home('register', 'sent');
    }
    $email = strtolower(trim(post_value('email')));
    if (strlen($email) > 100 || !is_email($email)) {
        redirect_home('register', 'email');
    }
    if (!within_rate('signup', 8, 15 * MINUTE_IN_SECONDS)) {
        redirect_home('register', 'wait');
    }
    if (email_exists($email)) {
        redirect_home('register', 'sent');
    }
    $time = time();
    $key = hash_hmac('sha256', $email, wp_salt('auth'));
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $table = $wpdb->prefix . 'md_signup';
    $changed = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$table} (email_key, email, token_hash, sent_at, expires_at)
         VALUES (%s, %s, %s, %d, %d)",
        $key, $email, $hash, $time, $time + SIGNUP_TTL
    ));
    if ($changed === 0) {
        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET email = %s, token_hash = %s, sent_at = %d, expires_at = %d, claimed_at = 0
             WHERE email_key = %s AND sent_at <= %d AND (claimed_at = 0 OR claimed_at <= %d)",
            $email, $hash, $time, $time + SIGNUP_TTL, $key, $time - RESEND_DELAY, $time - RESEND_DELAY
        ));
    }
    if ($changed === 0) {
        redirect_home('register', 'sent');
    }
    if ($changed === false) {
        redirect_home('register', 'mail');
    }
    $link = home(['md' => 'confirm', 'k' => $token], 'pievienoties');
    $message = "Lai izveidotu mājdzīvnieka profilu, atver šo saiti un pabeidz reģistrāciju:\n\n"
        . $link . "\n\nSaite derīga 45 minūtes. Ja reģistrāciju neuzsāki, šo vēstuli vari ignorēt.";
    if (!wp_mail($email, 'Apstiprini e-pastu — Maniem dzīvniekiem', $message)) {
        $wpdb->delete($table, ['email_key' => $key, 'token_hash' => $hash]);
        redirect_home('register', 'mail');
    }
    redirect_home('register', 'sent');
}

function pending_signup($token) {
    global $wpdb;
    if (!preg_match('/\A[0-9a-f]{64}\z/D', $token)) {
        return null;
    }
    return $wpdb->get_row($wpdb->prepare(
        "SELECT email_key, email, token_hash FROM {$wpdb->prefix}md_signup
         WHERE token_hash = %s AND expires_at > %d AND (claimed_at = 0 OR claimed_at <= %d)",
        hash('sha256', $token), time(), time() - RESEND_DELAY
    ));
}

function length_of($value) {
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    $length = preg_match_all('/./us', $value);
    return $length === false ? strlen($value) : $length;
}

function complete_signup() {
    global $wpdb;
    $token = post_value('k');
    if (!form_is_valid('md_complete_signup')) {
        redirect_home('register', 'form');
    }
    $pending = pending_signup($token);
    if (!$pending) {
        redirect_home('register', 'expired');
    }
    $name = trim(sanitize_text_field(post_value('pet_name')));
    $password = post_value('password');
    if ($name === '' || length_of($name) > 40 || length_of($password) < 12 || length_of($password) > 200
        || trim($password) !== $password || strpos($password, "\0") !== false) {
        redirect_home('confirm', 'profile', 'pievienoties', $token);
    }
    $now = time();
    $table = $wpdb->prefix . 'md_signup';
    $claimed = $wpdb->query($wpdb->prepare(
        "UPDATE {$table} SET claimed_at = %d WHERE email_key = %s AND token_hash = %s
         AND expires_at > %d AND (claimed_at = 0 OR claimed_at <= %d)",
        $now, $pending->email_key, $pending->token_hash, $now, $now - RESEND_DELAY
    ));
    if ($claimed !== 1) {
        redirect_home('register', 'expired');
    }
    $email = $pending->email;
    if (email_exists($email)) {
        $wpdb->delete($table, ['email_key' => $pending->email_key, 'token_hash' => $pending->token_hash]);
        redirect_home('login', 'exists');
    }
    $id = wp_insert_user([
        'user_login' => 'pet-' . bin2hex(random_bytes(10)),
        'user_pass' => $password,
        'user_email' => $email,
        'display_name' => $name,
        'nickname' => $name,
        'role' => 'subscriber',
        'meta_input' => [MEMBER_META => 1, FIRST_PROFILE_META => 1],
    ]);
    if (is_wp_error($id)) {
        $wpdb->update($table, ['claimed_at' => 0], ['email_key' => $pending->email_key, 'token_hash' => $pending->token_hash]);
        redirect_home('confirm', 'failed', 'pievienoties', $token);
    }
    $wpdb->delete($table, ['email_key' => $pending->email_key, 'token_hash' => $pending->token_hash]);
    $user = wp_signon(['user_login' => $email, 'user_password' => $password, 'remember' => false], is_ssl());
    if (is_wp_error($user)) {
        redirect_home('login', 'created');
    }
    if ((int) $user->ID !== (int) $id) {
        wp_clear_auth_cookie();
        redirect_home('login', 'created');
    }
    first_profile_redirect($id);
}

function login_destination($value) {
    return in_array($value, ['invitations', 'calendar', 'profile'], true) || discussion_login_id($value) ? $value : '';
}

function redirect_login($destination, $notice = '') {
    $args = array_filter(['md' => 'login', 'md_next' => $destination, 'md_msg' => $notice], 'strlen');
    wp_safe_redirect(home($args, 'pievienoties'), 303, 'Maniem-dzivniekiem');
    exit;
}

function login() {
    $destination = login_destination(post_value('md_next'));
    if (!form_is_valid('md_login')) {
        redirect_login($destination, 'form');
    }
    $email = trim(post_value('email'));
    $password = post_value('password');
    if (!is_email($email) || $password === '' || length_of($password) > 200) {
        redirect_login($destination, 'login');
    }
    if (!within_rate('login', 20, 15 * MINUTE_IN_SECONDS)) {
        redirect_login($destination, 'wait');
    }
    $user = wp_signon(['user_login' => $email, 'user_password' => $password, 'remember' => false], is_ssl());
    if (is_wp_error($user)) {
        redirect_login($destination, 'login');
    }
    if (get_user_meta($user->ID, FIRST_PROFILE_META, true)) {
        first_profile_redirect($user->ID);
    }
    if ($destination === 'invitations') {
        redirect_home('invitations', '', 'ielugumi');
    }
    if ($destination === 'calendar') {
        redirect_home('profile', '', 'aprupes-kalendars');
    }
    if ($destination === 'profile') {
        redirect_home('profile', '', 'profils');
    }
    if ($note_id = discussion_login_id($destination)) {
        redirect_discussion($note_id);
    }
    redirect_home('', '', 'siena');
}

function first_profile_redirect($id) {
    delete_user_meta($id, FIRST_PROFILE_META);
    redirect_home('profile', 'profile_ready', 'profils');
}

function redirect_note_error($notice) {
    $args = ['md_msg' => $notice, 'md_compose' => '1'];
    if (post_value('md_note_view') === 'mine') {
        $args['md'] = 'mine';
    }
    wp_safe_redirect(home($args, 'siena'), 303, 'Maniem-dzivniekiem');
    exit;
}

function write_note() {
    if (!is_member() || !form_is_valid('md_write_note')) {
        redirect_note_error('form');
    }
    $body = trim(sanitize_textarea_field(post_value('note')));
    $visibility = post_value('visibility');
    $input = trim(post_value('social_url'));
    $social = [];
    if ($input !== '') {
        foreach (array_keys(profile_social_fields()) as $network) {
            $url = normalize_social_url($network, $input);
            if ($url !== '') {
                $social = ['network' => $network, 'url' => $url];
                break;
            }
        }
        if (!$social) {
            redirect_note_error('note_social');
        }
    }
    if (($body === '' && !$social) || length_of($body) > NOTE_LIMIT || !in_array($visibility, ['private', 'publish'], true)) {
        redirect_note_error('note');
    }
    if (!within_rate('write:' . get_current_user_id(), 20, 10 * MINUTE_IN_SECONDS)) {
        redirect_note_error('wait');
    }
    $post = [
        'post_type' => POST_TYPE,
        'post_status' => $social ? 'draft' : $visibility,
        'post_author' => get_current_user_id(),
        'post_content' => $body,
        'post_title' => $body !== '' ? wp_trim_words($body, 10, '…') : profile_social_fields()[$social['network']] . ' ieraksts',
        'comment_status' => 'closed',
        'ping_status' => 'closed',
    ];
    if ($social) {
        $post['meta_input'] = [NOTE_SOCIAL_META => $social];
    }
    $id = wp_insert_post(wp_slash($post), true);
    if (is_wp_error($id) || !$id) {
        redirect_note_error('failed');
    }
    if ($social) {
        $attached = get_post_meta($id, NOTE_SOCIAL_META, true) === $social;
        $updated = $attached ? wp_update_post(['ID' => $id, 'post_status' => $visibility], true) : false;
        if (!$updated || is_wp_error($updated)) {
            wp_delete_post($id, true);
            redirect_note_error('failed');
        }
    }
    redirect_home($visibility === 'private' ? 'mine' : '', 'saved', 'siena', '', true);
}

function get_notes($mine, $page, $author = 0, array $friends = []) {
    $args = [
        'post_type' => POST_TYPE,
        'post_status' => 'publish',
        'posts_per_page' => PAGE_SIZE,
        'paged' => $page,
        'orderby' => ['date' => 'DESC', 'ID' => 'DESC'],
        'ignore_sticky_posts' => true,
        'suppress_filters' => true,
    ];
    if ($mine && is_member()) {
        $args['post_status'] = ['publish', 'private'];
        $args['author'] = get_current_user_id();
    }
    if ($author > 0) {
        $args['author'] = $author;
    }
    if ($friends) {
        $args['author__in'] = $friends;
    }
    return new \WP_Query($args);
}

function notice_text($code) {
    return [
        'sent' => 'Ja adresi var izmantot reģistrācijai, drīzumā saņemsi apstiprinājuma saiti. Pārbaudi arī mēstuļu mapi.',
        'email' => 'Ievadi derīgu e-pasta adresi.',
        'expired' => 'Saite vairs nav derīga. Pieprasi jaunu apstiprinājuma saiti.',
        'mail' => 'Pašlaik vēstuli neizdevās nosūtīt. Mēģini vēlāk.',
        'wait' => 'Pārāk daudz mēģinājumu. Pagaidi dažas minūtes un mēģini vēlreiz.',
        'form' => 'Veidlapas derīguma laiks beidzies. Mēģini vēlreiz.',
        'profile' => 'Ievadi mīluļa vārdu līdz 40 rakstzīmēm un paroli no 12 līdz 200 rakstzīmēm bez atstarpēm sākumā vai beigās.',
        'created' => 'E-pasts apstiprināts. Ienāc ar savu e-pasta adresi un paroli.',
        'exists' => 'Šai e-pasta adresei jau ir konts. Vari tajā ienākt.',
        'login' => 'E-pasta adrese vai parole nav pareiza.',
        'reset_requested' => 'Saite paroles atjaunošanai nosūtīta. Pārbaudi arī mēstuļu mapi.',
        'note' => 'Ievadi tekstu līdz ' . NOTE_LIMIT . ' rakstzīmēm vai pievieno saiti. Izvēlies, kam ieraksts būs redzams.',
        'note_social' => 'Pievieno saiti uz Instagram foto ierakstu vai Facebook publikāciju.',
        'paw_unavailable' => 'Šim ierakstam ķepiņu pievienot nevar.',
        'comment_input' => 'Ievadi komentāru līdz ' . COMMENT_LIMIT . ' rakstzīmēm.',
        'comment_saved' => 'Komentārs publicēts.',
        'comment_deleted' => 'Komentārs izdzēsts.',
        'comment_unavailable' => 'Komentārs vairs nav pieejams.',
        'saved' => 'Ieraksts saglabāts.',
        'profile_saved' => 'Mīluļa profils saglabāts.',
        'profile_visibility_saved' => 'Profila redzamība saglabāta.',
        'profile_visibility_form' => 'Veidlapa vairs nav derīga. Mēģini vēlreiz.',
        'profile_visibility_wait' => 'Pārāk daudz izmaiņu īsā laikā. Mēģini vēlāk.',
        'profile_visibility_failed' => 'Profila redzamību neizdevās saglabāt. Mēģini vēlreiz.',
        'profile_ready' => 'Profils izveidots. Tagad vari pievienot mīluļa foto, norādīt vecumu un izvēlēties, ko rādīt publiski.',
        'friend_saved' => 'Mīlulis pievienots tavam draugu lokam.',
        'friend_removed' => 'Mīlulis noņemts no tava draugu loka.',
        'friend_unavailable' => 'Šo mīluli pašlaik nevar pievienot draugu lokam.',
        'friend_group' => 'Izvēlies draugu grupu.',
        'friend_failed' => 'Draugu loka izmaiņas neizdevās saglabāt. Mēģini vēlreiz.',
        'friend_form' => 'Veidlapas derīguma laiks beidzies. Mēģini vēlreiz.',
        'friend_wait' => 'Pārāk daudz izmaiņu īsā laikā. Mēģini vēlreiz pēc dažām minūtēm.',
        'profile_choices' => 'Pārbaudi dzīvnieka veidu, šķirni un barības veidu.',
        'profile_age' => 'Pārbaudi dzimšanas gadu un mēnesi.',
        'profile_text' => 'Kāds no profila laukiem pārsniedz atļauto garumu.',
        'profile_media_instagram' => 'Ievadi saiti uz Instagram foto ierakstu.',
        'profile_media_facebook' => 'Ievadi saiti uz Facebook foto vai ierakstu.',
        'avatar_saved' => 'Mīluļa foto saglabāts.',
        'avatar_removed' => 'Mīluļa foto noņemts.',
        'avatar_missing' => 'Izvēlies foto un mēģini vēlreiz.',
        'avatar_type' => 'Izvēlies derīgu JPEG, PNG vai WebP attēlu.',
        'avatar_limits' => 'Izvēlies attēlu līdz 8 MB un 16 megapikseļiem.',
        'avatar_failed' => 'Foto neizdevās saglabāt. Mēģini ar citu attēlu.',
        'avatar_form' => 'Veidlapas derīguma laiks beidzies. Mēģini vēlreiz.',
        'avatar_wait' => 'Pārāk daudz foto augšupielāžu. Pagaidi dažas minūtes un mēģini vēlreiz.',
        'reminder_saved' => 'Atgādinājums saglabāts.',
        'reminder_completed' => 'Atgādinājums atzīmēts kā paveikts.',
        'reminder_reopened' => 'Atgādinājums atkal ir ieplānots.',
        'reminder_deleted' => 'Atgādinājums izdzēsts.',
        'reminder_input' => 'Izvēlies atgādinājuma veidu un derīgu datumu. Piezīme drīkst būt līdz ' . REMINDER_NOTE_LIMIT . ' rakstzīmēm.',
        'reminder_missing' => 'Atgādinājums nav pieejams.',
        'reminder_limit' => 'Kalendārā var glabāt līdz ' . REMINDER_LIMIT . ' atgādinājumiem. Lai pievienotu jaunu, izdzēs kādu veco.',
        'reminder_failed' => 'Kalendāra izmaiņas neizdevās saglabāt. Mēģini vēlreiz.',
        'reminder_form' => 'Veidlapas derīguma laiks beidzies. Mēģini vēlreiz.',
        'reminder_wait' => 'Pārāk daudz izmaiņu īsā laikā. Pagaidi dažas minūtes un mēģini vēlreiz.',
        'connection_sent' => 'Ielūgums nosūtīts.',
        'connection_queued' => 'Ielūgums pievienots. E-pastu mēģināsim nosūtīt vēlreiz.',
        'connection_accepted' => 'Ielūgums pieņemts. Mīlulis ir tavā draugu lokā.',
        'connection_declined' => 'Ielūgums noraidīts.',
        'connection_removed' => 'Saikne noņemta abiem mīluļiem.',
        'connection_exists' => 'Šobrīd jaunu ielūgumu šim mīlulim nosūtīt nevar.',
        'connection_group' => 'Izvēlies, kurai grupai nosūtīt ielūgumu.',
        'connection_family_species' => 'Radinieku saiknei abos profilos jānorāda viens un tas pats konkrēts dzīvnieka veids.',
        'connection_unavailable' => 'Ielūgums vai mīluļa profils vairs nav pieejams.',
        'connection_failed' => 'Izmaiņas neizdevās saglabāt. Mēģini vēlreiz.',
        'connection_form' => 'Veidlapas derīguma laiks beidzies. Mēģini vēlreiz.',
        'connection_wait' => 'Nosūtīts daudz ielūgumu. Mēģini vēlreiz vēlāk.',
        'failed' => 'Darbību neizdevās pabeigt. Mēģini vēlreiz.',
    ][$code] ?? '';
}

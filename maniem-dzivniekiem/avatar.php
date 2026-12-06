<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

const AVATAR_UPLOAD_LIMIT = 8 * MB_IN_BYTES;
const AVATAR_PIXEL_LIMIT = 16000000;
const AVATAR_EDGE = 384;
const AVATAR_BYTES = 48 * KB_IN_BYTES;

add_action('admin_post_md_save_avatar', __NAMESPACE__ . '\\save_avatar');
add_action('admin_post_md_remove_avatar', __NAMESPACE__ . '\\remove_avatar');
add_action('template_redirect', __NAMESPACE__ . '\\serve_avatar', -1);
add_action('delete_user', __NAMESPACE__ . '\\delete_avatar_data');
add_action('wpmu_delete_user', __NAMESPACE__ . '\\delete_avatar_data');

function avatar_option($user_id) {
    return 'md_pet_avatar_' . (int) $user_id;
}

function has_avatar($user_id) {
    return get_option(avatar_option($user_id), '') !== '';
}

function delete_avatar_data($user_id) {
    delete_option(avatar_option($user_id));
}

function output_avatar($user_id, $class) {
    $url = home(['md_avatar' => (int) $user_id]);
    printf('<img src="%s" class="%s" alt="" width="44" height="44" loading="lazy" decoding="async">',
        esc_url($url), esc_attr($class));
}

function save_avatar() {
    if (!is_member() || !form_is_valid('md_save_avatar')) {
        redirect_home('profile', 'avatar_form', 'profila-foto');
    }
    $upload = $_FILES['avatar'] ?? [];
    $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    $path = $upload['tmp_name'] ?? null;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        redirect_home('profile', 'avatar_limits', 'profila-foto');
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        redirect_home('profile', 'avatar_missing', 'profila-foto');
    }
    $size = filesize($path);
    if (!$size || $size > AVATAR_UPLOAD_LIMIT) {
        redirect_home('profile', 'avatar_limits', 'profila-foto');
    }
    $info = wp_getimagesize($path);
    if (!is_array($info) || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
        redirect_home('profile', 'avatar_type', 'profila-foto');
    }
    if (!$info[0] || !$info[1] || $info[0] > intdiv(AVATAR_PIXEL_LIMIT, $info[1])) {
        redirect_home('profile', 'avatar_limits', 'profila-foto');
    }
    $id = get_current_user_id();
    if (!within_rate('avatar:' . $id, 6, 10 * MINUTE_IN_SECONDS)) {
        redirect_home('profile', 'avatar_wait', 'profila-foto');
    }

    $webp = compress_avatar($path, $info);
    if ($webp === '') {
        redirect_home('profile', 'avatar_failed', 'profila-foto');
    }

    $key = avatar_option($id);
    $encoded = base64_encode($webp);
    if (!update_option($key, $encoded, false) && get_option($key, '') !== $encoded) {
        redirect_home('profile', 'avatar_failed', 'profila-foto');
    }
    redirect_home('profile', 'avatar_saved', 'profila-foto');
}

function compress_avatar($path, array $info) {
    $decoder = [
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png' => 'imagecreatefrompng',
        'image/webp' => 'imagecreatefromwebp',
    ][$info['mime']];
    if (!function_exists($decoder) || !function_exists('imagewebp')) {
        return '';
    }
    $source = @$decoder($path);
    if (!$source) {
        return '';
    }
    $orientation = 1;
    if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($path, 'IFD0');
        $orientation = (int) ($exif['Orientation'] ?? 1);
    }

    foreach ([AVATAR_EDGE, 256, 192] as $edge) {
        $scale = min(1.0, $edge / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $avatar = imagecreatetruecolor($width, $height);
        if (!$avatar) {
            return '';
        }
        imagealphablending($avatar, false);
        imagesavealpha($avatar, true);
        if (!imagecopyresampled($avatar, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1])) {
            return '';
        }
        $avatar = orient_avatar($avatar, $orientation);

        foreach ([82, 68, 54] as $quality) {
            ob_start();
            $ok = @imagewebp($avatar, null, $quality);
            $data = ob_get_clean();
            if ($ok && is_string($data) && strlen($data) <= AVATAR_BYTES
                && substr($data, 0, 4) === 'RIFF' && substr($data, 8, 4) === 'WEBP') {
                return $data;
            }
        }
        unset($avatar);
    }
    return '';
}

function orient_avatar($avatar, $orientation) {
    $angle = [3 => 180, 5 => -90, 6 => -90, 7 => -90, 8 => 90][$orientation] ?? 0;
    if ($angle !== 0) {
        $rotated = imagerotate($avatar, $angle, 0);
        if ($rotated) {
            $avatar = $rotated;
        }
    }
    if (in_array($orientation, [2, 5], true)) {
        imageflip($avatar, IMG_FLIP_HORIZONTAL);
    } elseif (in_array($orientation, [4, 7], true)) {
        imageflip($avatar, IMG_FLIP_VERTICAL);
    }
    return $avatar;
}

function remove_avatar() {
    if (!is_member() || !form_is_valid('md_remove_avatar')) {
        redirect_home('profile', 'avatar_form', 'profila-foto');
    }
    $id = get_current_user_id();
    delete_avatar_data($id);
    redirect_home('profile', has_avatar($id) ? 'avatar_failed' : 'avatar_removed', 'profila-foto');
}

function serve_avatar() {
    if (!isset($_GET['md_avatar'])) {
        return;
    }
    nocache_headers();
    header('X-Content-Type-Options: nosniff');
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        status_header(405);
        header('Allow: GET, HEAD');
        exit;
    }

    $value = query_value('md_avatar');
    $id = ctype_digit($value) ? (int) $value : 0;
    $own = $id > 0 && is_member() && get_current_user_id() === $id;
    if ($id === 0 || (!$own && !public_pet_profile($id) && !has_public_notes($id))) {
        status_header(404);
        exit;
    }

    $image = base64_decode(get_option(avatar_option($id), ''), true);
    $fallback = !$image;
    if ($fallback) {
        $image = file_get_contents(__DIR__ . '/assets/avatar-paw.png');
    }
    if (!$image) {
        status_header(404);
        exit;
    }
    header('Content-Type: ' . ($fallback ? 'image/png' : 'image/webp'));
    header('Content-Length: ' . strlen($image));
    if ($method === 'GET') {
        echo $image;
    }
    exit;
}

function has_public_notes($author_id) {
    return (bool) get_posts([
        'post_type' => POST_TYPE,
        'post_status' => 'publish',
        'author' => $author_id,
        'posts_per_page' => 1,
        'fields' => 'ids',
        'suppress_filters' => true,
    ]);
}

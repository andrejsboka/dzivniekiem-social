<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

const PROFILE_PUBLIC_META = '_md_pet_profile_public';

add_action('admin_post_md_save_profile', __NAMESPACE__ . '\\save_pet_profile');
add_action('admin_post_md_save_profile_visibility', __NAMESPACE__ . '\\save_pet_visibility');
add_action('delete_user', __NAMESPACE__ . '\\delete_pet_profile');
add_action('wpmu_delete_user', __NAMESPACE__ . '\\delete_pet_profile');

function profile_species() {
    return [
        'dog' => 'Suns', 'cat' => 'Kaķis', 'rabbit' => 'Trusis', 'guinea_pig' => 'Jūrascūciņa',
        'hamster' => 'Kāmis', 'rat' => 'Žurka', 'mouse' => 'Pele', 'chinchilla' => 'Šinšilla',
        'degu' => 'Degu', 'ferret' => 'Sesks', 'hedgehog' => 'Ezis', 'parrot' => 'Papagailis',
        'canary' => 'Kanārijputniņš', 'bird' => 'Cits putns', 'chicken' => 'Vista',
        'turtle' => 'Bruņurupucis', 'lizard' => 'Ķirzaka', 'snake' => 'Čūska',
        'amphibian' => 'Abinieks', 'fish' => 'Zivs', 'invertebrate' => 'Bezmugurkaulnieks',
        'horse' => 'Zirgs', 'pony' => 'Ponijs', 'donkey' => 'Ēzelis',
        'goat' => 'Kaza', 'sheep' => 'Aita', 'pig' => 'Cūka', 'other' => 'Cits dzīvnieks',
    ];
}

function profile_breeds() {
    static $data;
    if ($data === null) {
        $raw = file_get_contents(__DIR__ . '/assets/pet-breeds.json');
        $data = $raw ? (json_decode($raw, true)['breeds'] ?? []) : [];
    }
    return $data;
}

function breed_choices_common() {
    return ['mixed' => 'Jaukta šķirne', 'unknown' => 'Šķirne nav zināma', 'other' => 'Cita šķirne'];
}

function profile_food_types() {
    return [
        'dry' => 'Sausā barība', 'wet' => 'Mitrā barība', 'fresh' => 'Svaiga barība',
        'hay' => 'Siens un zaļbarība', 'grain' => 'Graudi un sēklas',
        'specialised' => 'Specializēta barība', 'mixed' => 'Dažāda barība', 'other' => 'Cits barības veids',
    ];
}

function profile_text_fields() {
    return [
        'bio' => ['Par mīluli', 420, true],
        'habits' => ['Ieradumi', 240, true],
        'pastime' => ['Mīļākā rotaļlieta vai nodarbe', 120, false],
        'favorite_food' => ['Mīļākā barība', 100, false],
        'clinic' => ['Mīļākā veterinārā klīnika', 100, false],
    ];
}

function profile_social_fields() {
    return ['instagram' => 'Instagram', 'facebook' => 'Facebook'];
}

function profile_option($id) {
    return 'md_pet_profile_' . (int) $id;
}

function pet_profile($id) {
    $data = get_option(profile_option($id), []);
    $profile = is_array($data) ? $data : [];
    $visibility = get_user_meta($id, PROFILE_PUBLIC_META, true);
    if ($visibility !== '') {
        $profile['public'] = $visibility === '1';
    }
    return $profile;
}

function delete_pet_profile($id) {
    delete_option(profile_option($id));
}

function public_pet_profile($id) {
    return $id > 0 && !empty(pet_profile($id)['public']) && (bool) get_user_meta($id, MEMBER_META, true);
}

function can_group_as_family($one, $other) {
    $species = pet_profile($one)['species'] ?? '';
    $broad_types = ['bird', 'parrot', 'turtle', 'lizard', 'snake', 'amphibian', 'fish', 'invertebrate', 'other'];
    return is_string($species) && isset(profile_species()[$species]) && !in_array($species, $broad_types, true)
        && $species === (pet_profile($other)['species'] ?? '');
}

function pet_profile_url($id, $preview = false) {
    $args = ['md_pet' => (int) $id];
    if ($preview) {
        $args['md'] = 'preview';
    }
    return home($args);
}

function edit_profile_url($anchor = 'profils') {
    return home(['md' => 'profile'], $anchor);
}

function profile_age_label(array $age) {
    $year = (int) ($age['year'] ?? 0);
    $month = (int) ($age['month'] ?? 0);
    if (!$year) {
        return '';
    }
    $now = current_datetime();
    $years = max(0, (int) $now->format('Y') - $year);
    if (!$month) {
        if ($years === 0) {
            return 'Mazāk par gadu';
        }
        return $years . (latvian_singular($years) ? ' gads' : ' gadi') . ' (aptuveni)';
    }
    $months = max(0, $years * 12 + (int) $now->format('n') - $month);
    if ($months === 0) {
        return 'Mazāk par mēnesi';
    }
    if ($months < 12) {
        return $months . (latvian_singular($months) ? ' mēnesis' : ' mēneši');
    }
    $years = intdiv($months, 12);
    return $years . (latvian_singular($years) ? ' gads' : ' gadi');
}

function latvian_singular($number) {
    return $number % 10 === 1 && $number % 100 !== 11;
}

function profile_labels(array $profile) {
    $species = $profile['species'] ?? '';
    $breed = $profile['breed'] ?? '';
    $breed_options = (profile_breeds()[$species] ?? []) + breed_choices_common();
    $labels = [
        'species' => ['Dzīvnieks', $species === 'other'
            ? (($profile['species_other'] ?? '') ?: 'Cits dzīvnieks')
            : (profile_species()[$species] ?? '')],
        'breed' => ['Šķirne', $breed_options[$breed] ?? ''],
        'age' => ['Vecums', profile_age_label($profile['age'] ?? [])],
        'food_type' => ['Barības veids', profile_food_types()[$profile['food_type'] ?? ''] ?? ''],
    ];
    foreach (profile_text_fields() as $key => $definition) {
        $labels[$key] = [$definition[0], $profile[$key] ?? ''];
    }
    return $labels;
}

function profile_checkbox($profile, $field, $label) {
    printf('<label class="md-field-visibility"><input type="checkbox" name="visibility[]" value="%s" %s aria-label="%s"> <span>Publiski</span></label>',
        esc_attr($field), checked(in_array($field, $profile['visible'] ?? [], true), true, false),
        esc_attr($label . ' — rādīt publiski'));
}

function profile_select_options(array $options, $current, $blank = 'Nav norādīts') {
    printf('<option value="">%s</option>', esc_html($blank));
    foreach ($options as $key => $label) {
        printf('<option value="%s" %s>%s</option>', esc_attr($key), selected($current, (string) $key, false), esc_html($label));
    }
}

function normalize_social_url($network, $input) {
    if (strlen($input) > 600 || preg_match('/[\x00-\x20\x7f\\\\]/', $input)) {
        return '';
    }
    $url = wp_parse_url($input);
    if (!is_array($url) || strtolower($url['scheme'] ?? '') !== 'https'
        || array_intersect(['user', 'pass', 'port'], array_keys($url))) {
        return '';
    }
    $host = strtolower($url['host'] ?? '');
    $path = $url['path'] ?? '';
    if ($network === 'instagram') {
        return in_array($host, ['instagram.com', 'www.instagram.com'], true)
            && preg_match('~\A/p/([A-Za-z0-9_-]{4,32})/?\z~D', $path, $parts)
            ? 'https://www.instagram.com/p/' . $parts[1] . '/' : '';
    }
    if ($network !== 'facebook' || !in_array($host, ['facebook.com', 'www.facebook.com', 'm.facebook.com'], true)) {
        return '';
    }
    $base = 'https://www.facebook.com';
    if (preg_match('~\A/(?:[A-Za-z0-9.]{1,100}/posts/[A-Za-z0-9]{4,155}|[A-Za-z0-9.]{1,100}/photos/(?:a\.[0-9]+/)?[0-9]+|share/p/[A-Za-z0-9]{5,30})/?\z~D', $path)) {
        return $base . '/' . trim($path, '/') . '/';
    }
    parse_str($url['query'] ?? '', $query);
    $number = static function ($value) {
        return is_string($value) && preg_match('/\A[0-9]{4,30}\z/D', $value);
    };
    if (in_array($path, ['/photo', '/photo.php'], true) && $number($query['fbid'] ?? null)) {
        return $base . '/photo.php?fbid=' . $query['fbid'];
    }
    if ($path === '/permalink.php' && $number($query['id'] ?? null)
        && is_string($query['story_fbid'] ?? null) && preg_match('/\A[A-Za-z0-9]{4,155}\z/D', $query['story_fbid'])) {
        return $base . '/permalink.php?story_fbid=' . $query['story_fbid'] . '&id=' . $query['id'];
    }
    return '';
}

function profile_embed_url($network, $input, $show_text = false) {
    $canonical = normalize_social_url($network, $input);
    if ($canonical === '' || strpos($canonical, '/share/p/') !== false) {
        return '';
    }
    return $network === 'instagram' ? $canonical . 'embed/' :
        'https://www.facebook.com/plugins/post.php?href=' . rawurlencode($canonical) . '&show_text='
        . ($show_text ? 'true' : 'false') . '&width=500';
}

function write_pet_visibility($id, $visibility) {
    return update_user_meta($id, PROFILE_PUBLIC_META, $visibility)
        || get_user_meta($id, PROFILE_PUBLIC_META, true) === $visibility;
}

function save_pet_visibility() {
    if (!is_member() || !form_is_valid('md_save_profile_visibility')) {
        redirect_home('profile', 'profile_visibility_form', 'profila-redzamiba');
    }
    $id = get_current_user_id();
    $visibility = post_value('profile_public');
    if (!in_array($visibility, ['0', '1'], true)) {
        redirect_home('profile', 'profile_visibility_form', 'profila-redzamiba');
    }
    if (!within_rate('profile:' . $id, 12, 10 * MINUTE_IN_SECONDS)) {
        redirect_home('profile', 'profile_visibility_wait', 'profila-redzamiba');
    }
    if (!write_pet_visibility($id, $visibility)) {
        redirect_home('profile', 'profile_visibility_failed', 'profila-redzamiba');
    }
    redirect_home('profile', 'profile_visibility_saved', 'profila-redzamiba');
}

function save_pet_profile() {
    if (!is_member() || !form_is_valid('md_save_profile')) {
        redirect_home('profile', 'form', 'profils');
    }
    $id = get_current_user_id();
    if (!within_rate('profile:' . $id, 12, 10 * MINUTE_IN_SECONDS)) {
        redirect_home('profile', 'wait', 'profils');
    }
    $species = post_value('species');
    $breed = post_value('breed');
    $food_type = post_value('food_type');
    if (($species !== '' && !isset(profile_species()[$species]))
        || ($breed !== '' && !isset(profile_breeds()[$species][$breed]) && !isset(breed_choices_common()[$breed]))
        || ($species === '' && $breed !== '')
        || ($food_type !== '' && !isset(profile_food_types()[$food_type]))) {
        redirect_home('profile', 'profile_choices', 'profils');
    }

    $now = current_datetime();
    $year = post_value('birth_year');
    $month = post_value('birth_month');
    if (($year !== '' && (!preg_match('/\A[0-9]{4}\z/D', $year) || (int) $year < (int) $now->format('Y') - 200
        || (int) $year > (int) $now->format('Y')))
        || ($month !== '' && ($year === '' || !preg_match('/\A(?:[1-9]|1[0-2])\z/D', $month)
        || ((int) $year === (int) $now->format('Y') && (int) $month > (int) $now->format('n'))))) {
        redirect_home('profile', 'profile_age', 'profils');
    }

    // Older versions submitted the visibility checkbox with the profile details.
    $legacy_form = post_value('profile_details_only') !== '1';
    $data = [
        'public' => $legacy_form ? post_value('profile_public') === '1' : !empty(pet_profile($id)['public']),
        'species' => $species,
        'species_other' => $species === 'other' ? sanitize_text_field(post_value('species_other')) : '',
        'breed' => $breed,
        'age' => $year !== '' ? ['year' => (int) $year, 'month' => (int) $month] : [],
        'food_type' => $food_type,
        'visible' => [],
    ];
    if (length_of($data['species_other']) > 45) {
        redirect_home('profile', 'profile_text', 'profils');
    }

    foreach (profile_text_fields() as $key => $definition) {
        $input = post_value($key);
        $data[$key] = $definition[2] ? sanitize_textarea_field($input) : sanitize_text_field($input);
        if (length_of($data[$key]) > $definition[1]) {
            redirect_home('profile', 'profile_text', 'profils');
        }
    }

    foreach (profile_social_fields() as $key => $label) {
        $input = trim(post_value($key));
        $data[$key] = $input === '' ? '' : normalize_social_url($key, $input);
        if ($input !== '' && $data[$key] === '') {
            redirect_home('profile', 'profile_media_' . $key, 'profila-saites');
        }
    }

    $visibility = $_POST['visibility'] ?? [];
    if (is_array($visibility)) {
        foreach (array_keys(profile_labels($data) + profile_social_fields()) as $key) {
            if (in_array($key, $visibility, true)) {
                $data['visible'][] = $key;
            }
        }
    }

    $option = profile_option($id);
    if (!update_option($option, $data, false) && get_option($option, []) !== $data) {
        redirect_home('profile', 'failed', 'profils');
    }
    if ($legacy_form && !write_pet_visibility($id, $data['public'] ? '1' : '0')) {
        redirect_home('profile', 'profile_visibility_failed', 'profila-redzamiba');
    }
    redirect_home('profile', 'profile_saved', 'profils', '', true);
}

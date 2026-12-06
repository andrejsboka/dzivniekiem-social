<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

if ($profile_editor) :
    $id = get_current_user_id();
    $profile = pet_profile($id);
    $profile_public = !empty($profile['public']);
    $name = wp_get_current_user()->display_name;
    $species = $profile['species'] ?? '';
    $age = $profile['age'] ?? [];
    $current_year = (int) current_datetime()->format('Y');
    $months = [
        1 => 'Janvāris', 2 => 'Februāris', 3 => 'Marts', 4 => 'Aprīlis', 5 => 'Maijs', 6 => 'Jūnijs',
        7 => 'Jūlijs', 8 => 'Augusts', 9 => 'Septembris', 10 => 'Oktobris', 11 => 'Novembris', 12 => 'Decembris',
    ];
    $photo_message = strpos($code, 'avatar_') === 0;
    $has_avatar = has_avatar($id);
    $calendar_message = strpos($code, 'reminder_') === 0;
    $visibility_message = strpos($code, 'profile_visibility_') === 0;
    $welcome = $code === 'profile_ready';
    $success = in_array($code, ['profile_saved', 'profile_ready', 'avatar_saved', 'avatar_removed'], true);
    ?>
    <section class="md-pet-heading" id="profils" tabindex="-1">
        <?php if (!$welcome) : ?><a class="md-text-link" href="<?php echo esc_url($wall); ?>">← Kopienas siena</a><?php endif; ?>
        <div class="md-pet-heading-line">
            <div class="md-pet-intro">
                <details class="md-avatar-settings" id="profila-foto"<?php echo $photo_message ? ' open' : ''; ?>>
                    <summary class="md-avatar-toggle">
                        <?php output_avatar($id, 'md-pet-photo'); ?>
                        <span class="md-avatar-edit-mark" aria-hidden="true">✎</span>
                        <span class="screen-reader-text"><?php echo $has_avatar ? 'Mainīt mīluļa foto' : 'Pievienot mīluļa foto'; ?></span>
                    </summary>
                    <div class="md-avatar-panel md-card">
                        <?php if ($photo_message && $message !== '') : ?>
                            <p class="md-notice<?php echo $success ? '' : ' md-notice-error'; ?>" role="status"><?php echo esc_html($message); ?></p>
                        <?php endif; ?>
                        <form class="md-avatar-form" action="<?php echo esc_url($handler); ?>" method="post" enctype="multipart/form-data">
                            <?php form_fields('md_save_avatar'); ?>
                            <label class="md-label" for="md-avatar-upload">Mīluļa foto</label>
                            <input id="md-avatar-upload" name="avatar" type="file" accept="image/jpeg,image/png,image/webp" required
                                   aria-describedby="md-avatar-help">
                            <small id="md-avatar-help">JPEG, PNG vai WebP līdz 8 MB.</small>
                            <button class="md-button md-button-small" type="submit"><?php echo $has_avatar ? 'Nomainīt foto' : 'Saglabāt foto'; ?></button>
                        </form>
                        <?php if ($has_avatar) : ?>
                            <form class="md-avatar-remove" action="<?php echo esc_url($handler); ?>" method="post">
                                <?php form_fields('md_remove_avatar'); ?>
                                <button class="md-button md-button-quiet md-button-small" type="submit">Noņemt foto</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </details>
                <div>
                    <h1><?php echo esc_html($name); ?></h1>
                    <p><?php echo $welcome ? 'Mīluļa profila iestatījumi' : 'Mīluļa profils'; ?></p>
                </div>
            </div>
            <?php if (!$welcome) : ?>
                <div class="md-profile-actions">
                    <a class="md-button" href="<?php echo esc_url(friends_url()); ?>">Draugu loks</a>
                    <a class="md-button md-button-quiet" href="<?php echo esc_url(pet_profile_url($id, !$profile_public)); ?>">
                        <?php echo $profile_public ? 'Skatīt publisko profilu' : 'Priekšskatīt profilu'; ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <section class="md-profile md-card md-profile-visibility" id="profila-redzamiba" tabindex="-1" aria-labelledby="md-visibility-title">
        <h2 id="md-visibility-title"><?php echo $profile_public ? 'Publisks profils' : 'Privāts profils'; ?></h2>
        <?php if ($visibility_message && $message !== '') : ?>
            <p class="md-notice<?php echo $code === 'profile_visibility_saved' ? '' : ' md-notice-error'; ?>" role="status"><?php echo esc_html($message); ?></p>
        <?php endif; ?>
        <p><?php echo $profile_public
            ? 'Citi var atvērt mīluļa profilu no kopienas sienas un nosūtīt ielūgumu.'
            : 'Publiskie ieraksti paliek redzami sienā. Publicējot profilu, citi varēs nosūtīt ielūgumus un redzēt mīluļa vārdu, foto un publiski atzīmētos laukus.'; ?></p>
        <form action="<?php echo esc_url($handler); ?>" method="post">
            <?php form_fields('md_save_profile_visibility'); ?>
            <button type="submit" class="md-button<?php echo $profile_public ? ' md-button-quiet' : ''; ?>"
                    name="profile_public" value="<?php echo $profile_public ? '0' : '1'; ?>">
                <?php echo $profile_public ? 'Padarīt profilu privātu' : 'Publicēt profilu'; ?>
            </button>
        </form>
    </section>
    <?php if (!$welcome) { require __DIR__ . '/reminder-calendar.php'; } ?>
    <div class="md-pet-layout md-pet-layout-own">
        <form class="md-pet-editor md-card" action="<?php echo esc_url($handler); ?>" method="post" data-md-draft="profile">
            <?php form_fields('md_save_profile'); ?>
            <input type="hidden" name="profile_details_only" value="1">
            <?php if ($message !== '' && !$photo_message && !$calendar_message && !$visibility_message) : ?>
                <p class="md-notice<?php echo $success ? '' : ' md-notice-error'; ?>" role="status"><?php echo esc_html($message); ?></p>
            <?php endif; ?>

            <div class="md-pet-fields">
                <div class="md-pet-field">
                    <div class="md-pet-field-label"><label for="md-species">Dzīvnieks</label><?php profile_checkbox($profile, 'species', 'Dzīvnieks'); ?></div>
                    <select id="md-species" name="species" data-md-species data-md-draft-field>
                        <?php profile_select_options(profile_species(), $species); ?>
                    </select>
                    <div class="md-pet-other" data-md-other>
                        <label for="md-species-other">Cits dzīvnieks</label>
                        <input id="md-species-other" name="species_other" type="text" maxlength="45" data-md-draft-field
                               value="<?php echo esc_attr($profile['species_other'] ?? ''); ?>">
                    </div>
                </div>
                <div class="md-pet-field">
                    <div class="md-pet-field-label"><label for="md-breed">Šķirne</label><?php profile_checkbox($profile, 'breed', 'Šķirne'); ?></div>
                    <label class="md-pet-breed-search" data-md-breed-label hidden>
                        <span class="screen-reader-text">Meklēt šķirni</span>
                        <input type="search" data-md-breed-search placeholder="Meklēt šķirni">
                    </label>
                    <select id="md-breed" name="breed" data-md-breed data-md-draft-field>
                        <?php
                        $breed = $profile['breed'] ?? '';
                        profile_select_options(breed_choices_common(), $breed, 'Nav norādīta');
                        foreach (profile_breeds() as $animal => $options) :
                            ?>
                            <optgroup label="<?php echo esc_attr(profile_species()[$animal] ?? $animal); ?>" data-md-breeds="<?php echo esc_attr($animal); ?>">
                                <?php foreach ($options as $key => $label) : ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($breed, $key); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
                <fieldset class="md-pet-field md-pet-wide md-pet-age">
                    <legend>Vecums</legend>
                    <?php profile_checkbox($profile, 'age', 'Vecums'); ?>
                    <div class="md-pet-age-fields">
                        <label>
                            <span>Dzimšanas gads</span>
                            <input name="birth_year" type="number" inputmode="numeric" min="<?php echo esc_attr($current_year - 200); ?>" data-md-draft-field
                                   max="<?php echo esc_attr($current_year); ?>" value="<?php echo esc_attr($age['year'] ?? ''); ?>" placeholder="<?php echo esc_attr($current_year - 3); ?>">
                        </label>
                        <label>
                            <span>Dzimšanas mēnesis</span>
                            <select name="birth_month" data-md-draft-field>
                                <?php profile_select_options($months, (string) ($age['month'] ?? ''), 'Nav zināms'); ?>
                            </select>
                        </label>
                    </div>
                    <small>Profilā rādām vecumu. Ja zināms tikai gads, vecums ir aptuvens.</small>
                </fieldset>
                <div class="md-pet-field">
                    <div class="md-pet-field-label"><label for="md-food-type">Barības veids</label><?php profile_checkbox($profile, 'food_type', 'Barības veids'); ?></div>
                    <select id="md-food-type" name="food_type" data-md-draft-field>
                        <?php profile_select_options(profile_food_types(), $profile['food_type'] ?? ''); ?>
                    </select>
                </div>
                <?php foreach (profile_text_fields() as $key => [$label, $length, $multiline]) : ?>
                    <div class="md-pet-field<?php echo $multiline ? ' md-pet-wide' : ''; ?>">
                        <div class="md-pet-field-label"><label for="<?php echo esc_attr('md-profile-' . $key); ?>"><?php echo esc_html($label); ?></label><?php profile_checkbox($profile, $key, $label); ?></div>
                        <?php if ($multiline) : ?>
                            <textarea id="<?php echo esc_attr('md-profile-' . $key); ?>" name="<?php echo esc_attr($key); ?>"
                                      maxlength="<?php echo esc_attr($length); ?>" rows="3" data-md-draft-field><?php echo esc_textarea($profile[$key] ?? ''); ?></textarea>
                        <?php else : ?>
                            <input id="<?php echo esc_attr('md-profile-' . $key); ?>" name="<?php echo esc_attr($key); ?>" type="text"
                                   maxlength="<?php echo esc_attr($length); ?>" value="<?php echo esc_attr($profile[$key] ?? ''); ?>" data-md-draft-field>
                        <?php endif; ?>
                        <?php if ($key === 'clinic') : ?><small>Norādi tikai klīnikas nosaukumu.</small><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <section id="profila-saites" class="md-pet-social-fields" tabindex="-1" aria-labelledby="md-social-title">
                <h2 id="md-social-title">Foto no sociālajiem tīkliem</h2>
                <p>Pievieno saiti uz publisku foto ierakstu. Saturs tiek ielādēts no sociālā tīkla pēc skatītāja izvēles.</p>
                <?php foreach (profile_social_fields() as $key => $label) : ?>
                    <div class="md-pet-field">
                        <div class="md-pet-field-label"><label for="<?php echo esc_attr('md-profile-' . $key); ?>"><?php echo esc_html($label); ?></label><?php profile_checkbox($profile, $key, $label); ?></div>
                        <input id="<?php echo esc_attr('md-profile-' . $key); ?>" name="<?php echo esc_attr($key); ?>" type="url"
                               maxlength="600" value="<?php echo esc_attr($profile[$key] ?? ''); ?>" placeholder="https://" data-md-draft-field>
                    </div>
                <?php endforeach; ?>
            </section>
            <?php draft_controls(); ?>
            <button type="submit" class="md-button">Saglabāt profilu</button>
            <?php if ($welcome) : ?>
                <a class="md-text-link md-welcome-wall" href="<?php echo esc_url($wall); ?>">Pāriet uz kopienas sienu →</a>
            <?php endif; ?>
        </form>

    </div>
    <?php if ($welcome) { require __DIR__ . '/reminder-calendar.php'; } ?>
<?php elseif (!$profile_subject) : ?>
    <section class="md-empty md-card" id="profils">
        <h1>Profils nav pieejams</h1>
        <a class="md-text-link" href="<?php echo esc_url($wall); ?>">← Kopienas siena</a>
    </section>
<?php else :
    $profile = pet_profile($profile_subject);
    $name = get_the_author_meta('display_name', $profile_subject) ?: 'Mājdzīvnieks';
    $field_is_visible = static function ($key) use ($profile_preview, $profile) {
        return $profile_preview || in_array($key, $profile['visible'] ?? [], true);
    };
    $labels = profile_labels($profile);
    $visible = array_filter($labels, static function ($value, $key) use ($field_is_visible) {
        return $value[1] !== '' && $field_is_visible($key);
    }, ARRAY_FILTER_USE_BOTH);
    $can_add_friend = !$profile_preview && $member && get_current_user_id() !== $profile_subject && connections_ready();
    $friend_message = strpos($code, 'connection_') === 0;
    ?>
    <section class="md-pet-heading" id="profils" tabindex="-1">
        <a class="md-text-link" href="<?php echo esc_url($wall); ?>">← Kopienas siena</a>
        <div class="md-pet-heading-line">
            <div class="md-pet-intro">
                <?php output_avatar($profile_subject, 'md-pet-photo'); ?>
                <div>
                    <h1><?php echo esc_html($name); ?></h1>
                    <p><?php echo $profile_preview ? 'Privātais priekšskatījums' : 'Mīluļa profils'; ?></p>
                </div>
            </div>
            <?php if ($member && get_current_user_id() === $profile_subject) : ?>
                <a class="md-button md-button-quiet" href="<?php echo esc_url(edit_profile_url()); ?>">Rediģēt profilu</a>
            <?php endif; ?>
        </div>
    </section>
    <?php if ($can_add_friend) :
        $connection = connection_between(get_current_user_id(), $profile_subject);
        $group_labels = friend_groups();
        ?>
        <section class="md-profile md-card md-add-friend" id="md-add-friend" aria-labelledby="md-friend-title">
            <h2 id="md-friend-title">Draugu loks</h2>
            <?php if ($friend_message && $message !== '') :
                $friend_success = in_array($code, ['connection_sent', 'connection_queued'], true);
                ?>
                <p class="md-notice<?php echo $friend_success ? '' : ' md-notice-error'; ?>" role="status"><?php echo esc_html($message); ?></p>
            <?php endif; ?>
            <?php if ($connection && $connection->status === 'accepted') : ?>
                <p>Jūsu mīluļi ir grupā „<?php echo esc_html($group_labels[$connection->friend_group]); ?>”.</p>
                <a class="md-text-link" href="<?php echo esc_url(friends_url($connection->friend_group)); ?>">Uz draugu loku →</a>
            <?php elseif ($connection && $connection->status === 'pending') : ?>
                <?php if ((int) $connection->sender_id === get_current_user_id()) : ?>
                    <p>Ielūgums uz grupu „<?php echo esc_html($group_labels[$connection->friend_group]); ?>” gaida atbildi.</p>
                <?php else : ?>
                    <a class="md-text-link" href="<?php echo esc_url(invitation_url()); ?>">Atbildēt uz ielūgumu →</a>
                <?php endif; ?>
            <?php else : ?>
                <p>Kaimiņi var būt mājas vai pastaigu biedri. Saikne parādīsies abu mīluļu draugu lokā pēc ielūguma pieņemšanas.</p>
                <form class="md-friend-form md-invite-options" action="<?php echo esc_url($handler); ?>" method="post">
                    <?php form_fields('md_invite_pet'); ?>
                    <input type="hidden" name="pet_id" value="<?php echo esc_attr($profile_subject); ?>">
                    <button class="md-button" type="submit" name="friend_group" value="friends">Uzaicināt kā draugu</button>
                    <button class="md-button" type="submit" name="friend_group" value="neighbors">Uzaicināt kā kaimiņu</button>
                    <?php if (can_group_as_family(get_current_user_id(), $profile_subject)) : ?>
                        <button class="md-button" type="submit" name="friend_group" value="family">Uzaicināt kā radinieku</button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <div class="md-pet-layout md-pet-public-layout">
        <section class="md-pet-details md-card" aria-label="Par mīluli">
            <?php if (!$visible) : ?>
                <p>Profila apraksts vēl nav pievienots.</p>
            <?php else : ?>
                <?php if (isset($visible['bio'])) : ?>
                    <p class="md-pet-bio"><?php echo nl2br(esc_html($visible['bio'][1])); ?></p>
                    <?php unset($visible['bio']); ?>
                <?php endif; ?>
                <?php if ($visible) : ?>
                    <dl>
                        <?php foreach ($visible as [$label, $value]) : ?>
                            <div>
                                <dt><?php echo esc_html($label); ?></dt>
                                <dd><?php echo nl2br(esc_html($value)); ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
            <?php endif; ?>
            <?php foreach (profile_social_fields() as $key => $label) :
                if (!$field_is_visible($key) || empty($profile[$key])) {
                    continue;
                }
                render_social_card($key, $profile[$key]);
            ?>
            <?php endforeach; ?>
        </section>

        <section class="md-wall md-pet-posts" aria-labelledby="md-pet-post-title">
            <header class="md-wall-header"><h2 id="md-pet-post-title">Publiskie ieraksti</h2></header>
            <?php if ($message !== '' && !$friend_message) : ?>
                <p class="md-notice md-notice-error" role="status"><?php echo esc_html($message); ?></p>
            <?php endif; ?>
            <?php if ($notes->posts) : ?>
                <?php require __DIR__ . '/note-list.php'; ?>
            <?php else : ?>
                <div class="md-empty md-card"><p>Te vēl nav publisku ierakstu.</p></div>
            <?php endif; ?>
            <?php if ($page > 1 || $notes->max_num_pages > $page) : ?>
                <nav class="md-pager" aria-label="Ierakstu lapas">
                    <?php if ($page > 1) : ?>
                        <a class="md-text-link" href="<?php echo esc_url(add_query_arg('md_page', $page - 1, pet_profile_url($profile_subject, $profile_preview))); ?>">← Jaunāki</a>
                    <?php endif; ?>
                    <?php if ($notes->max_num_pages > $page) : ?>
                        <a class="md-text-link" href="<?php echo esc_url(add_query_arg('md_page', $page + 1, pet_profile_url($profile_subject, $profile_preview))); ?>">Vecāki →</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>

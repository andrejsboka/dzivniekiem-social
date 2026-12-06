<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

$view = query_value('md');
$member = is_member();
$logged_in = is_user_logged_in();
$account_first = !$logged_in && in_array($view, ['register', 'confirm', 'login'], true);
$show_hero = !$member && !$account_first;
$wall_heading = $show_hero ? 'h2' : 'h1';
$page = max(1, min(10000, absint(query_value('md_page'))));
$profile_view = isset($_GET['md_pet']);
$mine = $member && $view === 'mine' && !$profile_view;
$profile_editor = $member && $view === 'profile' && !$profile_view;
$friends_view = $member && $view === 'friends' && !$profile_view;
$invitations_view = $member && $view === 'invitations' && !$profile_view;
$discussion_view = $view === 'discussion' && !$profile_view;
$discussion_id = $discussion_view ? discussion_id(query_value('md_note')) : 0;
$discussion_note = $discussion_id ? get_post($discussion_id) : null;
if ($discussion_view && !note_has_discussion($discussion_note)) {
    $discussion_note = null;
    status_header(404);
}
$invitation_count = $member && connections_ready() ? incoming_invite_count(get_current_user_id()) : 0;
$profile_subject = 0;
$profile_preview = false;
if ($profile_view) {
    $requested = query_value('md_pet');
    $candidate = preg_match('/\A[1-9][0-9]{0,17}\z/D', $requested) ? (int) $requested : 0;
    $profile_preview = $view === 'preview' && $member && get_current_user_id() === $candidate;
    if ($profile_preview || ($view !== 'preview' && public_pet_profile($candidate))) {
        $profile_subject = $candidate;
    } else {
        status_header(404);
        header('X-Robots-Tag: noindex, nofollow');
    }
}
$notes = $profile_subject ? get_notes(false, $page, $profile_subject)
    : (!$profile_view && !$profile_editor && !$friends_view && !$invitations_view && !$discussion_view ? get_notes($mine, $page) : null);
$code = query_value('md_msg');
$composer_open = query_value('md_compose') === '1';
$message = notice_text($code);
$positive = in_array($code, ['sent', 'created', 'saved', 'reset_requested'], true);
$draft_receipt = $member && in_array($code, ['saved', 'profile_saved', 'comment_saved'], true)
    ? draft_token(query_value('md_draft')) : '';
$token = query_value('k');
$pending = !$logged_in && $view === 'confirm' ? pending_signup($token) : null;
if (!$logged_in && $view === 'confirm' && !$pending && $message === '') {
    $message = notice_text('expired');
}
$account_message = !$member && $message !== '' && !in_array($code, ['note', 'saved'], true);
$picture = plugins_url('assets/pets-together.webp', __FILE__);
$picture_small = plugins_url('assets/pets-together-small.webp', __FILE__);
$wall = home([], 'siena');
$signup = home(['md' => 'register'], 'pievienoties');
$signin = home(['md' => 'login'], 'pievienoties');
$my_wall = home(['md' => 'mine'], 'siena');
$handler = admin_url('admin-post.php');
?>
<!doctype html>
<html lang="lv">
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Mājas mīluļu kopienas siena. Dalies ar stāstiem vai pieraksti tos tikai sev.">
    <?php wp_head(); ?>
</head>
<body <?php body_class('md-home'); ?><?php if ($member) : ?>
    data-md-draft-account="<?php echo esc_attr(get_current_user_id()); ?>"
    data-md-draft-receipt="<?php echo esc_attr($draft_receipt); ?>"<?php endif; ?>>
<?php wp_body_open(); ?>
<a class="md-skip" href="<?php echo $discussion_view ? '#komentari' : ($invitations_view ? '#ielugumi' : ($friends_view ? '#draugu-loks' : ($profile_editor || $profile_view ? '#profils' : '#siena'))); ?>">Pāriet uz saturu</a>
<header class="md-header<?php echo $member ? ' md-header-member' : ''; ?>">
    <div class="md-wrap md-header-inner">
        <a class="md-brand" href="<?php echo esc_url(home()); ?>">
            <span class="md-brand-mark" aria-hidden="true"><span class="md-paw"></span></span>
            <span>Maniem <strong>dzīvniekiem</strong></span>
        </a>
        <nav class="md-site-nav" aria-label="Galvenā izvēlne">
            <a class="md-nav-wall" href="<?php echo esc_url($wall); ?>">Kopienas siena</a>
            <?php if ($member) : ?>
                <a href="<?php echo esc_url($my_wall); ?>">Mani ieraksti</a>
                <a href="<?php echo esc_url(edit_profile_url()); ?>">Profils</a>
                <a class="md-nav-invitations" href="<?php echo esc_url(invitation_url()); ?>" <?php if ($invitations_view) : ?>aria-current="page"<?php endif; ?>>
                    Ielūgumi<?php if ($invitation_count) : ?> <span class="md-invitation-count"><?php echo esc_html($invitation_count); ?></span><?php endif; ?>
                </a>
                <a class="md-button md-button-quiet" href="<?php echo esc_url(wp_logout_url(home())); ?>">Iziet</a>
            <?php elseif ($logged_in) : ?>
                <a class="md-button md-button-quiet" href="<?php echo esc_url(admin_url()); ?>">WordPress panelis</a>
            <?php else : ?>
                <a href="<?php echo esc_url($signin); ?>">Ienākt</a>
                <a class="md-button md-button-small" href="<?php echo esc_url($signup); ?>">Izveidot profilu</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="md-wrap md-main">
    <?php if ($profile_editor || $profile_view) : ?>
        <?php require __DIR__ . '/profile-screen.php'; ?>
    <?php elseif ($friends_view) : ?>
        <?php require __DIR__ . '/friends-screen.php'; ?>
    <?php elseif ($invitations_view) : ?>
        <?php require __DIR__ . '/invitation-screen.php'; ?>
    <?php elseif ($discussion_view) : ?>
        <?php require __DIR__ . '/discussion-screen.php'; ?>
    <?php else : ?>
    <?php if ($show_hero) : ?>
        <section class="md-hero" aria-labelledby="md-title">
            <div class="md-hero-copy">
                <h1 id="md-title">Tava mīluļa<br class="md-hero-break"> stāsts sākas te.</h1>
                <p>Dalies ar mīluļa ikdienu kopienas sienā vai pieraksti atmiņas tikai sev.</p>
                <div class="md-hero-actions">
                    <?php if (!$logged_in) : ?>
                        <a class="md-button" href="<?php echo esc_url($signup); ?>">Izveidot profilu <span aria-hidden="true">↗</span></a>
                    <?php endif; ?>
                    <a class="md-text-link" href="<?php echo esc_url($wall); ?>">Apskatīt sienu <span aria-hidden="true">↓</span></a>
                </div>
            </div>
            <div class="md-hero-photo">
                <img src="<?php echo esc_url($picture); ?>"
                     srcset="<?php echo esc_url($picture_small); ?> 720w, <?php echo esc_url($picture); ?> 1279w"
                     sizes="(max-width: 780px) 100vw, (max-width: 1200px) 53vw, 636px"
                     width="1279" height="720"
                     alt="Suns, kaķis un trusis kopā atpūšas uz dīvāna" fetchpriority="high">
            </div>
        </section>
    <?php endif; ?>

    <div class="md-layout<?php echo $account_first ? ' md-account-first' : ''; ?>">
        <section class="md-wall" id="siena" tabindex="-1" aria-labelledby="md-wall-title">
            <header class="md-wall-header">
                <<?php echo $wall_heading; ?> id="md-wall-title"><?php echo $mine ? 'Mani ieraksti' : 'Kopienas siena'; ?></<?php echo $wall_heading; ?>>
                <?php if ($member) : ?>
                    <div class="md-wall-actions">
                        <nav class="md-wall-tabs" aria-label="Ierakstu skats">
                            <a <?php if (!$mine) : ?>aria-current="page"<?php endif; ?> href="<?php echo esc_url($wall); ?>">Visiem</a>
                            <a <?php if ($mine) : ?>aria-current="page"<?php endif; ?> href="<?php echo esc_url($my_wall); ?>">Mani ieraksti</a>
                        </nav>
                        <form action="<?php echo esc_url($wall); ?>" method="get" data-md-composer-toggle>
                            <?php if ($mine) : ?><input type="hidden" name="md" value="mine"><?php endif; ?>
                            <?php if ($page > 1) : ?><input type="hidden" name="md_page" value="<?php echo esc_attr($page); ?>"><?php endif; ?>
                            <button class="md-button md-button-small" type="submit" name="md_compose"
                                    value="<?php echo $composer_open ? '0' : '1'; ?>" aria-controls="md-composer"
                                    aria-expanded="<?php echo $composer_open ? 'true' : 'false'; ?>">
                                <?php echo $composer_open ? 'Aizvērt formu' : 'Jauns ieraksts'; ?>
                            </button>
                        </form>
                    </div>
                <?php else : ?>
                    <p>Jaunākie publiskie ieraksti</p>
                <?php endif; ?>
            </header>
            <?php if (!$account_message && $message !== '' && $view !== 'profile') : ?>
                <p class="md-notice<?php echo $positive ? '' : ' md-notice-error'; ?>" role="status"><?php echo esc_html($message); ?></p>
            <?php endif; ?>
            <?php if ($member) : ?>
                <form id="md-composer" class="md-composer md-card" action="<?php echo esc_url($handler); ?>" method="post"
                      data-md-draft="post"<?php if (!$composer_open) : ?> hidden<?php endif; ?>>
                    <?php form_fields('md_write_note'); ?>
                    <?php if ($mine) : ?><input type="hidden" name="md_note_view" value="mine"><?php endif; ?>
                    <label class="md-label" for="md-note">Kas jauns tava mīluļa dzīvē?</label>
                    <textarea id="md-note" name="note" rows="3" maxlength="<?php echo esc_attr(NOTE_LIMIT); ?>"
                              aria-describedby="md-note-length" placeholder="Ieraksti, ko gribi atcerēties…" data-md-draft-field></textarea>
                    <small id="md-note-length" class="md-note-length" data-md-note-length>Līdz <?php echo esc_html(NOTE_LIMIT); ?> rakstzīmēm</small>
                    <div class="md-composer-social">
                        <label class="md-label" for="md-note-social">Instagram vai Facebook saite</label>
                        <input id="md-note-social" name="social_url" type="url" maxlength="600" placeholder="https://" data-md-draft-field>
                    </div>
                    <?php draft_controls(); ?>
                    <div class="md-composer-controls">
                        <div>
                            <label class="md-control-label" for="md-visibility">Redzamība</label>
                            <select id="md-visibility" name="visibility" data-md-draft-field>
                                <option value="private">Tikai man</option>
                                <option value="publish">Visiem</option>
                            </select>
                        </div>
                        <button class="md-button" type="submit">Saglabāt ierakstu</button>
                    </div>
                </form>
            <?php endif; ?>

            <?php if (!$notes->posts) : ?>
                <div class="md-empty md-card">
                    <span class="md-empty-icon" aria-hidden="true"><span class="md-paw"></span></span>
                    <h2><?php echo $mine ? 'Te vēl nav tavu ierakstu' : 'Te vēl nav publisku ierakstu'; ?></h2>
                    <p><?php echo $mine ? 'Pieraksti pirmo stāstu par savu mīluli.' : 'Kad kāds dalīsies ar stāstu, tas parādīsies šeit.'; ?></p>
                    <?php if (!$logged_in) : ?>
                        <a class="md-text-link" href="<?php echo esc_url($signup); ?>">Pievienoties <span aria-hidden="true">→</span></a>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <?php require __DIR__ . '/note-list.php'; ?>
            <?php endif; ?>
            <?php if ($page > 1 || $notes->max_num_pages > $page) : ?>
                <nav class="md-pager" aria-label="Ierakstu lapas">
                    <?php if ($page > 1) : ?>
                        <a class="md-text-link" href="<?php echo esc_url(home(array_filter(['md' => $mine ? 'mine' : '', 'md_page' => $page - 1]), 'siena')); ?>">← Jaunāki</a>
                    <?php endif; ?>
                    <?php if ($notes->max_num_pages > $page) : ?>
                        <a class="md-text-link" href="<?php echo esc_url(home(array_filter(['md' => $mine ? 'mine' : '', 'md_page' => $page + 1]), 'siena')); ?>">Vecāki →</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>

        <aside class="md-side" id="pievienoties" tabindex="-1">
            <?php if (!$logged_in) : ?>
                <div class="md-account md-card">
                    <?php if ($view === 'login') : ?>
                        <h2>Ienākt</h2>
                    <?php elseif ($pending) : ?>
                        <h2>Izveido mīluļa profilu</h2>
                        <p>E-pasts apstiprināts. Izvēlies sava mīluļa vārdu un paroli.</p>
                    <?php else : ?>
                        <h2>Pievienojies kopienai</h2>
                        <p>Apstiprini e-pastu, lai izveidotu sava mīluļa profilu.</p>
                    <?php endif; ?>
                    <?php if ($account_message) : ?>
                        <p class="md-notice<?php echo $positive ? '' : ' md-notice-error'; ?>" role="status"><?php echo esc_html($message); ?></p>
                    <?php endif; ?>
                    <form action="<?php echo esc_url($handler); ?>" method="post">
                        <?php if ($view === 'login') : ?>
                            <?php form_fields('md_login'); ?>
                            <?php $login_destination = login_destination(query_value('md_next')); ?>
                            <?php if ($login_destination !== '') : ?>
                                <input type="hidden" name="md_next" value="<?php echo esc_attr($login_destination); ?>">
                            <?php endif; ?>
                            <label class="md-label" for="md-login-email">E-pasta adrese</label>
                            <input id="md-login-email" name="email" type="email" autocomplete="username" maxlength="100" required>
                            <label class="md-label" for="md-login-password">Parole</label>
                            <input id="md-login-password" name="password" type="password" autocomplete="current-password" maxlength="200" required>
                            <button class="md-button" type="submit">Ienākt</button>
                            <div class="md-account-links">
                                <a href="<?php echo esc_url(wp_lostpassword_url(home(['md' => 'login', 'md_msg' => 'reset_requested'], 'pievienoties'))); ?>">Aizmirsi paroli?</a>
                                <a href="<?php echo esc_url($signup); ?>">Izveidot profilu</a>
                            </div>
                        <?php elseif ($pending) : ?>
                            <?php form_fields('md_complete_signup'); ?>
                            <input type="hidden" name="k" value="<?php echo esc_attr($token); ?>">
                            <label class="md-label" for="md-pet-name">Mīluļa vārds</label>
                            <input id="md-pet-name" name="pet_name" type="text" autocomplete="off" maxlength="40" required>
                            <label class="md-label" for="md-confirm-email">Apstiprinātā e-pasta adrese</label>
                            <input id="md-confirm-email" name="email" type="email" autocomplete="username" maxlength="100"
                                   value="<?php echo esc_attr($pending->email); ?>" readonly aria-describedby="md-confirm-email-help">
                            <small id="md-confirm-email-help">Ar šo adresi varēsi ienākt savā profilā.</small>
                            <label class="md-label" for="md-new-password">Parole</label>
                            <div class="md-password-field">
                                <input id="md-new-password" name="password" type="password" autocomplete="new-password"
                                       autocapitalize="none" autocorrect="off" spellcheck="false"
                                       minlength="12" maxlength="200" required aria-describedby="md-password-help">
                                <button type="button" class="md-button md-button-quiet" data-md-password-toggle
                                        aria-controls="md-new-password" hidden>Rādīt paroli</button>
                            </div>
                            <small id="md-password-help">Vismaz 12 rakstzīmes.</small>
                            <button class="md-button" type="submit">Izveidot profilu</button>
                        <?php else : ?>
                            <?php form_fields('md_request_signup'); ?>
                            <label class="md-label" for="md-signup-email">E-pasta adrese</label>
                            <input id="md-signup-email" name="email" type="email" autocomplete="email" maxlength="100" required placeholder="vards@piemers.lv">
                            <div class="md-honeypot" aria-hidden="true" inert>
                                <label for="md-site-field">Vietne</label>
                                <input id="md-site-field" name="website" type="text" tabindex="-1" autocomplete="off">
                            </div>
                            <button class="md-button" type="submit">Saņemt apstiprinājuma saiti</button>
                            <small>E-pasta adrese kopienas sienā nav redzama.</small>
                            <div class="md-account-links"><span>Jau ir profils?</span> <a href="<?php echo esc_url($signin); ?>">Ienākt</a></div>
                        <?php endif; ?>
                    </form>
                </div>
            <?php elseif ($member) : ?>
                <div class="md-profile md-card">
                    <div class="md-profile-header">
                        <?php output_avatar(get_current_user_id(), 'md-profile-avatar'); ?>
                        <div>
                            <h2><?php echo esc_html(wp_get_current_user()->display_name); ?></h2>
                            <a class="md-text-link" href="<?php echo esc_url(edit_profile_url()); ?>">Rediģēt profilu <span aria-hidden="true">→</span></a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="md-visibility-guide">
                <h2>Kas redz tavus ierakstus?</h2>
                <dl>
                    <div><dt>Visiem</dt><dd>Ieraksts redzams kopienas sienā.</dd></div>
                    <div><dt>Tikai man</dt><dd>Ieraksts paliek tavos pierakstos.</dd></div>
                </dl>
            </div>
        </aside>
    </div>
    <?php endif; ?>
</main>

<footer class="md-footer">
    <div class="md-wrap md-footer-inner">
        <a href="<?php echo esc_url(home()); ?>">Maniem dzīvniekiem</a>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>

<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

$public_ids = [];
foreach ($notes->posts as $note) {
    if ($note->post_status === 'publish') {
        $public_ids[] = (int) $note->ID;
    }
}
$viewer = $member ? get_current_user_id() : 0;
$paws = paw_states($public_ids, $viewer);
$comment_totals = comment_counts($public_ids);
?>
<div class="md-preview-preference" data-md-preview-preference hidden>
    <div>
        <strong>Instagram un Facebook priekšskatījumi</strong>
        <small id="md-preview-description">Ar tavu atļauju publiskie ieraksti atvērsies automātiski. Meta var saņemt tavu IP adresi un izmantot sīkdatnes. Šo izvēli vari mainīt jebkurā brīdī.</small>
    </div>
    <div class="md-preview-controls">
        <button class="md-button md-button-small md-button-quiet" type="button" data-md-preview-choice="1"
                aria-describedby="md-preview-description">Ieslēgt</button>
        <button class="md-button md-button-small md-button-quiet" type="button" data-md-preview-choice="0"
                aria-describedby="md-preview-description">Turpināt bez tiem</button>
    </div>
</div>
<div class="md-notes">
    <?php foreach ($notes->posts as $note) :
        $id = (int) $note->ID;
        $author = (int) $note->post_author;
        $name = get_the_author_meta('display_name', $author) ?: 'Mājdzīvnieks';
        $profile_link = !$profile_view && public_pet_profile($author) ? pet_profile_url($author) : '';
        $social = get_post_meta($id, NOTE_SOCIAL_META, true);
        $body = $note->post_content;
        preg_match('/\A.{0,400}/us', $body, $snippet);
        $lines = explode("\n", $snippet[0] ?? $body, 5);
        $excerpt = trim(implode("\n", array_slice($lines, 0, 4)));
        ?>
        <article class="md-note md-card" id="<?php echo esc_attr('md-note-' . $id); ?>">
            <header class="md-note-header">
                <?php if ($profile_link) : ?>
                    <a class="md-note-avatar-link" href="<?php echo esc_url($profile_link); ?>"
                       aria-label="<?php echo esc_attr($name . ' — mīluļa profils'); ?>">
                        <?php output_avatar($author, 'md-note-avatar'); ?>
                    </a>
                <?php else : ?>
                    <?php output_avatar($author, 'md-note-avatar'); ?>
                <?php endif; ?>
                <div>
                    <h2><?php if ($profile_link) : ?>
                            <a class="md-note-author-link" href="<?php echo esc_url($profile_link); ?>"><?php echo esc_html($name); ?></a>
                        <?php else : ?>
                            <?php echo esc_html($name); ?>
                        <?php endif; ?></h2>
                    <time datetime="<?php echo esc_attr(get_post_time(DATE_W3C, true, $note)); ?>">
                        <?php echo esc_html(get_the_date('j. F Y', $note)); ?>
                    </time>
                    <?php if (!$profile_view && !$profile_link && $note->post_status === 'publish') : ?>
                        <p class="md-note-profile-status">Profils nav publisks<?php if ($author === $viewer) : ?>
                            · <a href="<?php echo esc_url(edit_profile_url('profila-redzamiba')); ?>">Mainīt redzamību</a>
                        <?php endif; ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($mine) : ?>
                    <span class="md-visibility"><?php echo $note->post_status === 'private' ? 'Tikai man' : 'Visiem'; ?></span>
                <?php endif; ?>
            </header>
            <?php if ($body !== '' && $excerpt !== $body) : ?>
                <details class="md-note-fold">
                    <summary>
                        <span class="md-note-preview"><?php echo nl2br(esc_html($excerpt)); ?>…</span>
                        <span class="md-note-expand">Lasīt tālāk</span>
                        <span class="md-note-collapse">Rādīt mazāk</span>
                    </summary>
                    <p><?php echo nl2br(esc_html($body)); ?></p>
                </details>
            <?php elseif ($body !== '') : ?>
                <p><?php echo nl2br(esc_html($body)); ?></p>
            <?php endif; ?>
            <?php if (is_array($social) && isset($social['network'], $social['url'])) : ?>
                <?php render_social_card($social['network'], $social['url'], $note->post_status === 'publish'); ?>
            <?php endif; ?>
            <?php if ($note->post_status === 'publish' && (paws_ready() || comments_ready())) :
                $state = $paws[$id] ?? empty_paw_state();
                $pressed = $state['pressed'];
                $count = $state['count'];
                ?>
                <footer class="md-note-footer">
                    <?php if (paws_ready() && $viewer) :
                        $verb = $pressed ? 'Noņemt ķepiņu' : 'Pievienot ķepiņu';
                        ?>
                        <form class="md-paw-form" action="<?php echo esc_url($handler); ?>" method="post" data-md-paw-form>
                            <?php form_fields('md_set_paw'); ?>
                            <input type="hidden" name="post_id" value="<?php echo esc_attr($id); ?>">
                            <input type="hidden" name="pressed" value="<?php echo $pressed ? '0' : '1'; ?>">
                            <input type="hidden" name="from" value="<?php echo $discussion_view ? 'discussion' : ($friends_view ? 'friends' : ($profile_view ? 'profile' : ($mine ? 'mine' : 'wall'))); ?>">
                            <?php if ($friends_view) : ?>
                                <input type="hidden" name="md_group" value="<?php echo esc_attr($friends_group); ?>">
                            <?php endif; ?>
                            <input type="hidden" name="md_page" value="<?php echo esc_attr($page); ?>">
                            <button class="md-paw-pill" type="submit" aria-pressed="<?php echo $pressed ? 'true' : 'false'; ?>"
                                    aria-label="<?php echo esc_attr($verb . ' — ' . $count); ?>" title="<?php echo esc_attr($verb); ?>">
                                <span class="md-paw" aria-hidden="true"></span>
                                <span data-md-paw-count><?php echo esc_html($count); ?></span>
                            </button>
                            <span class="md-paw-error" data-md-paw-error role="status"></span>
                        </form>
                    <?php elseif (paws_ready()) : ?>
                        <span class="md-paw-pill md-paw-static" role="img" aria-label="<?php echo esc_attr('Ķepiņas pie ieraksta — ' . $count); ?>">
                            <span class="md-paw" aria-hidden="true"></span>
                            <span data-md-paw-count><?php echo esc_html($count); ?></span>
                        </span>
                    <?php endif; ?>
                    <?php if (comments_ready() && note_has_discussion($note)) : ?>
                        <a class="md-comment-link" href="<?php echo esc_url(discussion_url($id)); ?>"
                           <?php if ($discussion_view) : ?>aria-current="page"<?php endif; ?>>
                            Komentāri <span><?php echo esc_html((int) ($comment_totals[$id]->quantity ?? 0)); ?></span>
                        </a>
                    <?php endif; ?>
                </footer>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>

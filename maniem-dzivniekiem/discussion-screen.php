<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;
?>
<section class="md-discussion" id="komentari" tabindex="-1" aria-labelledby="md-discussion-title">
    <a class="md-text-link" href="<?php echo esc_url($wall); ?>">← Kopienas siena</a>
    <h1 id="md-discussion-title">Komentāri</h1>
    <?php if (!$discussion_note || !comments_ready()) : ?>
        <p class="md-notice md-notice-error"><?php echo $discussion_note ? 'Komentāri pašlaik nav pieejami.' : 'Ieraksts nav pieejams.'; ?></p>
    <?php else :
        $notes = (object) ['posts' => [$discussion_note]];
        require __DIR__ . '/note-list.php';
        $before = discussion_id(query_value('md_before'));
        $comments = read_comments($discussion_id, $before);
        $has_older = count($comments) > COMMENT_PAGE_SIZE;
        if ($has_older) {
            array_pop($comments);
        }
        ?>
        <?php if ($message !== '') : ?>
            <p class="md-notice<?php echo in_array($code, ['comment_saved', 'comment_deleted'], true) ? '' : ' md-notice-error'; ?>"
               role="status"><?php echo esc_html($message); ?></p>
        <?php endif; ?>
        <?php if ($member) : ?>
            <form class="md-composer md-card md-comment-form" action="<?php echo esc_url($handler); ?>" method="post"
                  data-md-draft="<?php echo esc_attr('comment:' . $discussion_id); ?>">
                <?php form_fields('md_write_comment', 'md_write_comment_' . $discussion_id); ?>
                <input type="hidden" name="post_id" value="<?php echo esc_attr($discussion_id); ?>">
                <input type="hidden" name="comment_request" value="<?php echo esc_attr(bin2hex(random_bytes(16))); ?>">
                <label class="md-label" for="md-comment">Pievieno komentāru</label>
                <textarea id="md-comment" name="comment" rows="3" required data-md-draft-field
                          data-md-comment-limit="<?php echo esc_attr(COMMENT_LIMIT); ?>" aria-describedby="md-comment-length"></textarea>
                <small class="md-note-length" id="md-comment-length">Līdz <?php echo esc_html(COMMENT_LIMIT); ?> rakstzīmēm</small>
                <?php draft_controls(); ?>
                <button class="md-button" type="submit">Publicēt komentāru</button>
            </form>
        <?php elseif (!$logged_in) : ?>
            <p><a class="md-text-link" href="<?php echo esc_url(home(['md' => 'login', 'md_next' => 'discussion:' . $discussion_id], 'pievienoties')); ?>">Ienāc, lai komentētu</a></p>
        <?php endif; ?>
        <?php if ($comments) : ?>
            <ol class="md-comment-list">
                <?php foreach ($comments as $comment) :
                    $author = (int) $comment->user_id;
                    $name = get_the_author_meta('display_name', $author) ?: 'Mājdzīvnieks';
                    ?>
                    <li class="md-card md-comment">
                        <header>
                            <strong><?php echo esc_html($name); ?></strong>
                            <time datetime="<?php echo esc_attr(get_date_from_gmt($comment->created_at, DATE_W3C)); ?>">
                                <?php echo esc_html(get_date_from_gmt($comment->created_at, 'd.m.Y H:i')); ?>
                            </time>
                        </header>
                        <p><?php echo esc_html($comment->body); ?></p>
                        <?php if (can_delete_comment($author)) : ?>
                            <form action="<?php echo esc_url($handler); ?>" method="post">
                                <?php form_fields('md_delete_comment', 'md_delete_comment_' . $comment->id); ?>
                                <input type="hidden" name="post_id" value="<?php echo esc_attr($discussion_id); ?>">
                                <input type="hidden" name="comment_id" value="<?php echo esc_attr($comment->id); ?>">
                                <button class="md-text-link" type="submit">Dzēst komentāru</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php else : ?>
            <p class="md-comment-empty"><?php echo $before ? 'Vecāku komentāru nav.' : 'Vēl nav komentāru.'; ?></p>
        <?php endif; ?>
        <?php if ($before || $has_older) : ?>
            <nav class="md-pager" aria-label="Komentāru lapas">
                <?php if ($before) : ?>
                    <a class="md-text-link" href="<?php echo esc_url(discussion_url($discussion_id)); ?>">← Jaunākie komentāri</a>
                <?php endif; ?>
                <?php if ($has_older) : ?>
                    <a class="md-text-link" href="<?php echo esc_url(discussion_url($discussion_id, ['md_before' => (int) end($comments)->id])); ?>">Vecāki komentāri →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

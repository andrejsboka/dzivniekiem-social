<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

$recipient = get_current_user_id();
$invites = connections_ready() ? incoming_invites($recipient, $page) : null;
$groups = friend_groups();
$success = in_array($code, ['connection_accepted', 'connection_declined'], true);
?>
<section class="md-invitations" id="ielugumi" tabindex="-1" aria-labelledby="md-invitation-title">
    <a class="md-text-link" href="<?php echo esc_url(friends_url()); ?>">← Draugu loks</a>
    <header class="md-wall-header md-friends-header">
        <h1 id="md-invitation-title">Ielūgumi</h1>
        <p>Pieņem ielūgumu, lai abi mīluļi redzētu saikni savā draugu lokā.</p>
    </header>
    <?php if (strpos($code, 'connection_') === 0 && $message !== '') : ?>
        <p class="md-notice<?php echo $success ? '' : ' md-notice-error'; ?>" role="status"><?php echo esc_html($message); ?></p>
    <?php endif; ?>
    <div class="md-card md-invitation-list">
        <?php if ($invites === null) : ?>
            <p>Ielūgumi pašlaik nav pieejami. Mēģini vēlāk.</p>
        <?php elseif (!$invites) : ?>
            <p>Nav jaunu ielūgumu.</p>
        <?php else : ?>
            <ul>
                <?php foreach ($invites as $invite) :
                    $sender = (int) $invite->sender_id;
                    $name = get_the_author_meta('display_name', $sender) ?: 'Mājdzīvnieks';
                    $can_accept = $invite->friend_group !== 'family' || can_group_as_family($sender, $recipient);
                    ?>
                    <li>
                        <div>
                            <?php if (public_pet_profile($sender)) : ?>
                                <a class="md-friend-pet" href="<?php echo esc_url(pet_profile_url($sender)); ?>"><?php echo esc_html($name); ?></a>
                            <?php else : ?>
                                <strong><?php echo esc_html($name); ?></strong>
                            <?php endif; ?>
                            <p>Ielūgums uz grupu „<?php echo esc_html($groups[$invite->friend_group]); ?>”</p>
                            <?php if (!$can_accept) : ?>
                                <p><?php echo esc_html(notice_text('connection_family_species')); ?></p>
                            <?php endif; ?>
                        </div>
                        <form class="md-friend-form" action="<?php echo esc_url($handler); ?>" method="post">
                            <?php form_fields('md_answer_invite'); ?>
                            <input type="hidden" name="pet_id" value="<?php echo esc_attr($sender); ?>">
                            <?php if ($can_accept) : ?>
                                <button class="md-button md-button-small" type="submit" name="answer" value="accepted">Pieņemt</button>
                            <?php endif; ?>
                            <button class="md-button md-button-small md-button-quiet" type="submit" name="answer" value="declined">Noraidīt</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php if ($invites !== null && ($page > 1 || $invitation_count > $page * PAGE_SIZE)) : ?>
        <nav class="md-pager" aria-label="Ielūgumu lapas">
            <?php if ($page > 1) : ?><a class="md-text-link" href="<?php echo esc_url(invitation_url($page - 1)); ?>">← Jaunāki</a><?php endif; ?>
            <?php if ($invitation_count > $page * PAGE_SIZE) : ?><a class="md-text-link" href="<?php echo esc_url(invitation_url($page + 1)); ?>">Vecāki →</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>

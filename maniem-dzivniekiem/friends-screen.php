<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

$friends_group = friend_group_key(query_value('md_group'));
$saved_friends = friends_ready() ? pet_friends(get_current_user_id()) : null;
$groups = friend_groups();
$selected_friends = [];
$authors = [];
foreach ($saved_friends ?? [] as $friend) {
    if ($friends_group !== '' && $friends_group !== $friend['friend_group']) {
        continue;
    }
    $pet = (int) $friend['pet_id'];
    $public = public_pet_profile($pet);
    $selected_friends[] = [$pet, friend_group_key($friend['friend_group']), $public, $friend['mutual']];
    if ($public) {
        $authors[] = $pet;
    }
}
$notes = $authors ? get_notes(false, $page, 0, $authors) : null;
?>
<section class="md-friends" id="draugu-loks" tabindex="-1" aria-labelledby="md-friends-title">
    <a class="md-text-link" href="<?php echo esc_url(edit_profile_url()); ?>">← Mans profils</a>
    <header class="md-wall-header md-friends-header">
        <h1 id="md-friends-title">Mana mīluļa draugu loks</h1>
        <p>Uzaicini mīluļus no viņu publiskajiem profiliem. Tavs saraksts ir redzams tikai tev.</p>
    </header>
    <?php if ((strpos($code, 'friend_') === 0 || strpos($code, 'connection_') === 0) && $message !== '') :
        $success = in_array($code, ['friend_saved', 'friend_removed', 'connection_removed'], true);
        ?>
        <p class="md-notice<?php echo $success ? '' : ' md-notice-error'; ?>" role="status"><?php echo esc_html($message); ?></p>
    <?php endif; ?>
    <?php if ($saved_friends === null) : ?>
        <p class="md-notice md-notice-error">Draugu loks pašlaik nav pieejams. Mēģini vēlāk.</p>
    <?php else : ?>
        <nav class="md-wall-tabs md-friend-groups" aria-label="Draugu grupas">
            <?php foreach (['' => 'Visi'] + $groups as $value => $label) : ?>
                <a <?php if ($friends_group === $value) : ?>aria-current="page"<?php endif; ?>
                    href="<?php echo esc_url(friends_url($value)); ?>"><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="md-layout md-friends-layout">
            <section aria-labelledby="md-friends-notes-title">
                <h2 id="md-friends-notes-title">Jaunākie publiskie ieraksti</h2>
                <?php if ($notes && $notes->posts) : ?>
                    <?php require __DIR__ . '/note-list.php'; ?>
                <?php else : ?>
                    <div class="md-empty md-card"><p>Šajā grupā vēl nav publisku ierakstu.</p></div>
                <?php endif; ?>
                <?php if ($notes && ($page > 1 || $notes->max_num_pages > $page)) : ?>
                    <nav class="md-pager" aria-label="Ierakstu lapas">
                        <?php if ($page > 1) : ?><a class="md-text-link" href="<?php echo esc_url(friends_url($friends_group, $page - 1)); ?>">← Jaunāki</a><?php endif; ?>
                        <?php if ($notes->max_num_pages > $page) : ?><a class="md-text-link" href="<?php echo esc_url(friends_url($friends_group, $page + 1)); ?>">Vecāki →</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </section>
            <aside class="md-profile md-card md-friend-list" aria-labelledby="md-friends-list-title">
                <h2 id="md-friends-list-title"><?php echo esc_html($groups[$friends_group] ?? 'Mīluļi draugu lokā'); ?></h2>
                <?php if (!$selected_friends) : ?>
                    <p>Šajā grupā vēl nav mīluļu.</p>
                    <a class="md-text-link" href="<?php echo esc_url($wall); ?>">Uz kopienas sienu →</a>
                <?php else : ?>
                    <ul>
                        <?php foreach ($selected_friends as [$friend_target, $friend_current, $friend_public, $mutual]) :
                            $friend_from = 'list';
                            ?>
                            <li>
                                <?php if ($friend_public) : ?>
                                    <a class="md-friend-pet" href="<?php echo esc_url(pet_profile_url($friend_target)); ?>">
                                        <?php output_avatar($friend_target, 'md-note-avatar'); ?>
                                        <strong><?php echo esc_html(get_the_author_meta('display_name', $friend_target) ?: 'Mājdzīvnieks'); ?></strong>
                                    </a>
                                <?php elseif ($mutual) : ?>
                                    <p><strong><?php echo esc_html(get_the_author_meta('display_name', $friend_target) ?: 'Mājdzīvnieks'); ?></strong> · Privāts profils</p>
                                <?php else : ?>
                                    <p>Profils vairs nav publisks.</p>
                                <?php endif; ?>
                                <?php if ($mutual) : ?>
                                    <form class="md-friend-form" action="<?php echo esc_url($handler); ?>" method="post">
                                        <?php form_fields('md_unlink_pet'); ?>
                                        <input type="hidden" name="pet_id" value="<?php echo esc_attr($friend_target); ?>">
                                        <input type="hidden" name="md_group" value="<?php echo esc_attr($friends_group); ?>">
                                        <button class="md-button md-button-small md-button-quiet" type="submit">Noņemt saikni</button>
                                    </form>
                                <?php else : ?>
                                    <?php require __DIR__ . '/friend-form.php'; ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </aside>
        </div>
    <?php endif; ?>
</section>

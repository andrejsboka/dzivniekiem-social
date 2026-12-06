<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;
?>
<form class="md-friend-form" action="<?php echo esc_url($handler); ?>" method="post">
    <?php form_fields('md_save_friend'); ?>
    <input type="hidden" name="pet_id" value="<?php echo esc_attr($friend_target); ?>">
    <input type="hidden" name="friend_from" value="<?php echo esc_attr($friend_from); ?>">
    <?php if ($friend_from === 'list') : ?>
        <input type="hidden" name="md_group" value="<?php echo esc_attr($friends_group); ?>">
    <?php endif; ?>
    <?php if ($friend_public) : ?>
        <label>
            <span class="screen-reader-text">Draugu grupa</span>
            <select name="friend_group" required>
                <option value="" <?php selected($friend_current, ''); ?> disabled>Izvēlies grupu</option>
                <?php foreach (friend_groups() as $value => $label) :
                    $unavailable = $value === 'family' && !can_group_as_family(get_current_user_id(), $friend_target);
                    if ($unavailable && $friend_current !== $value) {
                        continue;
                    }
                    ?>
                    <option value="<?php echo esc_attr($value); ?>" <?php selected($friend_current, $value); ?><?php if ($unavailable) : ?> disabled<?php endif; ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="md-button md-button-small<?php echo $friend_current === '' ? '' : ' md-button-quiet'; ?>" type="submit"
                name="friend_operation" value="save"><?php echo $friend_current === '' ? 'Pievienot' : 'Saglabāt'; ?></button>
    <?php endif; ?>
    <?php if ($friend_current !== '') : ?>
        <button class="md-button md-button-small md-button-quiet" type="submit" name="friend_operation" value="remove" formnovalidate>Noņemt</button>
    <?php endif; ?>
</form>

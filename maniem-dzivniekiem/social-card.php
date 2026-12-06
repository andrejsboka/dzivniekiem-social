<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

function render_social_card($network, $input, $allow_auto_preview = false) {
    $label = profile_social_fields()[$network] ?? '';
    $link = $label === '' ? '' : normalize_social_url($network, $input);
    if ($link === '') {
        return;
    }
    $embed = profile_embed_url($network, $link, $allow_auto_preview);
    ?>
    <div class="md-remote-media md-remote-media-<?php echo esc_attr($network); ?>">
        <strong class="md-remote-media-label">
            <span class="md-remote-media-icon" aria-hidden="true"><?php echo $network === 'facebook' ? 'f' : ''; ?></span>
            <?php echo esc_html($label); ?>
        </strong>
        <?php if ($embed) : ?>
            <div class="md-remote-media-embed" data-md-frame-slot></div>
        <?php endif; ?>
        <div class="md-remote-media-actions">
        <?php if ($embed) : ?>
            <button class="md-button md-button-quiet md-button-small" type="button" data-md-frame="<?php echo esc_url($embed); ?>"
                    <?php if ($allow_auto_preview) : ?>data-md-auto-preview<?php endif; ?>
                    data-md-frame-title="<?php echo esc_attr($label . ' ieraksts'); ?>" hidden>
                Rādīt ierakstu
            </button>
        <?php endif; ?>
        <a class="md-text-link" href="<?php echo esc_url($link); ?>" target="_blank" rel="noopener noreferrer">Atvērt <?php echo esc_html($label); ?> ↗</a>
        </div>
    </div>
    <?php
}


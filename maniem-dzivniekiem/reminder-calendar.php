<?php
namespace ManiemDzivniekiem;

defined('ABSPATH') || exit;

$reminders = reminders_ready() ? pet_reminders(get_current_user_id()) : null;
$kinds = reminder_kinds();
$today = current_datetime()->format('Y-m-d');
$edit_id = reminder_id(query_value('md_reminder'));
$editing = null;
$planned = [];
$completed = [];
foreach ($reminders ?? [] as $event) {
    if ((int) $event['id'] === $edit_id) {
        $editing = $event;
    }
    if ($event['completed']) {
        $completed[] = $event;
    } else {
        $planned[] = $event;
    }
}
$calendar_success = in_array($code, ['reminder_saved', 'reminder_completed', 'reminder_reopened', 'reminder_deleted'], true);
?>
<section class="md-calendar md-card" id="aprupes-kalendars" tabindex="-1" aria-labelledby="md-calendar-title">
    <header class="md-calendar-heading">
        <h2 id="md-calendar-title">Aprūpes kalendārs</h2>
        <p>Atgādinājumus redzi tikai tu. Par ieplānotu darbu nosūtīsim vienu e-pastu dienu pirms tā datuma.</p>
    </header>
    <?php if ($calendar_message && $message !== '') : ?>
        <p class="md-notice<?php echo $calendar_success ? '' : ' md-notice-error'; ?>" role="status"><?php echo esc_html($message); ?></p>
    <?php endif; ?>
    <?php if ($reminders === null) : ?>
        <p class="md-notice md-notice-error">Kalendārs pašlaik nav pieejams. Mēģini vēlāk.</p>
    <?php else : ?>
        <div class="md-calendar-layout">
            <div class="md-calendar-agenda">
                <h3>Ieplānotie darbi</h3>
                <?php if (!$planned) : ?>
                    <p class="md-calendar-empty">Pagaidām nav ieplānotu atgādinājumu.</p>
                <?php endif; ?>
                <?php foreach ([$planned, array_reverse($completed)] as $group => $events) :
                    if (!$events) {
                        continue;
                    }
                    if ($group === 1) : ?>
                        <details class="md-calendar-history">
                            <summary>Paveiktie darbi (<?php echo esc_html(count($events)); ?>)</summary>
                    <?php endif; ?>
                    <ul class="md-calendar-events">
                        <?php foreach ($events as $event) :
                            $past = !$event['completed'] && $event['due_on'] < $today;
                            $due_today = !$event['completed'] && $event['due_on'] === $today;
                            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $event['due_on'], wp_timezone());
                            $title = $kinds[$event['kind']] ?? $kinds['other'];
                            ?>
                            <li class="md-calendar-event<?php echo $past ? ' md-calendar-overdue' : ''; ?>">
                                <div>
                                    <time datetime="<?php echo esc_attr($event['due_on']); ?>"><?php echo esc_html($date ? wp_date('j. M Y', $date->getTimestamp()) : $event['due_on']); ?></time>
                                    <?php if ($past || $due_today) : ?>
                                        <span class="md-calendar-status"><?php echo $past ? 'Nokavēts' : 'Šodien'; ?></span>
                                    <?php endif; ?>
                                    <strong><?php echo esc_html($title); ?></strong>
                                    <?php if ($event['details'] !== '') : ?>
                                        <p><?php echo esc_html($event['details']); ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="md-calendar-actions">
                                    <a class="md-text-link" href="<?php echo esc_url(calendar_url((int) $event['id'])); ?>"
                                        aria-label="<?php echo esc_attr('Labot — ' . $title . ' — ' . $event['due_on']); ?>">Labot</a>
                                    <form action="<?php echo esc_url($handler); ?>" method="post">
                                        <?php form_fields('md_save_reminder'); ?>
                                        <input type="hidden" name="reminder_id" value="<?php echo esc_attr($event['id']); ?>">
                                        <button class="md-button md-button-small md-button-quiet" type="submit" name="operation" value="<?php echo $event['completed'] ? 'reopen' : 'complete'; ?>">
                                            <?php echo $event['completed'] ? 'Atjaunot' : 'Paveikts'; ?>
                                        </button>
                                    </form>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($group === 1) : ?>
                        </details>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <div class="md-calendar-setup" id="md-calendar-editor">
                <h3><?php echo $editing ? 'Labot atgādinājumu' : 'Jauns atgādinājums'; ?></h3>
                <?php if (!$editing && count($reminders) >= REMINDER_LIMIT) : ?>
                    <p><?php echo esc_html(notice_text('reminder_limit')); ?></p>
                <?php else : ?>
                    <form class="md-calendar-form md-pet-fields" action="<?php echo esc_url($handler); ?>" method="post">
                        <?php form_fields('md_save_reminder'); ?>
                        <input type="hidden" name="operation" value="<?php echo $editing ? 'edit' : 'add'; ?>">
                        <?php if ($editing) : ?>
                            <input type="hidden" name="reminder_id" value="<?php echo esc_attr($editing['id']); ?>">
                        <?php endif; ?>
                        <label class="md-pet-field md-pet-wide">
                            <span class="md-label">Veids</span>
                            <select name="kind" required>
                                <?php foreach ($kinds as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>" <?php selected($editing['kind'] ?? 'vaccination', $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="md-pet-field">
                            <span class="md-label">Datums</span>
                            <input type="date" name="due_on" required min="1000-01-01" max="9999-12-31"
                                   value="<?php echo esc_attr($editing['due_on'] ?? ''); ?>">
                        </label>
                        <label class="md-pet-field md-pet-wide">
                            <span class="md-label">Piezīme (nav obligāta)</span>
                            <input type="text" name="details" maxlength="<?php echo esc_attr(REMINDER_NOTE_LIMIT); ?>"
                                   value="<?php echo esc_attr($editing['details'] ?? ''); ?>">
                        </label>
                        <div class="md-calendar-actions md-pet-wide">
                            <button class="md-button md-button-small" type="submit">Saglabāt</button>
                            <?php if ($editing) : ?>
                                <a class="md-text-link" href="<?php echo esc_url(calendar_url()); ?>">Atcelt</a>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php if ($editing) : ?>
                        <form class="md-calendar-delete" action="<?php echo esc_url($handler); ?>" method="post">
                            <?php form_fields('md_save_reminder'); ?>
                            <input type="hidden" name="reminder_id" value="<?php echo esc_attr($editing['id']); ?>">
                            <button class="md-button md-button-small md-button-quiet" type="submit" name="operation" value="delete">Dzēst atgādinājumu</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

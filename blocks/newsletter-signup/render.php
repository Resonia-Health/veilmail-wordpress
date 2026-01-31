<?php
/**
 * Newsletter Signup Block - Server-side render
 *
 * @package VeilMail
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block default content.
 * @var WP_Block $block      Block instance.
 */

if (!defined('ABSPATH')) {
    exit;
}

// Generate unique ID for this form instance
$form_id = 'veil-mail-signup-' . wp_unique_id();

// Get attributes with defaults
$audience_id = !empty($attributes['audienceId']) ? $attributes['audienceId'] : veil_mail()->get_option('default_audience');
$title = $attributes['title'] ?? __('Subscribe to our newsletter', 'veil-mail');
$description = $attributes['description'] ?? __('Get the latest updates delivered straight to your inbox.', 'veil-mail');
$button_text = $attributes['buttonText'] ?? __('Subscribe', 'veil-mail');
$success_message = $attributes['successMessage'] ?? __('Thanks for subscribing!', 'veil-mail');
$show_name_field = !empty($attributes['showNameField']);
$name_placeholder = $attributes['namePlaceholder'] ?? __('Your name', 'veil-mail');
$email_placeholder = $attributes['emailPlaceholder'] ?? __('Your email address', 'veil-mail');
$alignment = $attributes['alignment'] ?? 'left';
$style = $attributes['style'] ?? 'default';

// Build inline styles
$inline_styles = array();
if (!empty($attributes['backgroundColor'])) {
    $inline_styles[] = 'background-color: ' . esc_attr($attributes['backgroundColor']);
}
if (!empty($attributes['textColor'])) {
    $inline_styles[] = 'color: ' . esc_attr($attributes['textColor']);
}

$button_styles = array();
if (!empty($attributes['buttonColor'])) {
    $button_styles[] = 'background-color: ' . esc_attr($attributes['buttonColor']);
}
if (!empty($attributes['buttonTextColor'])) {
    $button_styles[] = 'color: ' . esc_attr($attributes['buttonTextColor']);
}

// Build wrapper class
$wrapper_classes = array(
    'wp-block-veil-mail-newsletter-signup',
    'veil-mail-signup',
    'veil-mail-signup--' . esc_attr($style),
    'veil-mail-signup--align-' . esc_attr($alignment),
);

if (!empty($attributes['className'])) {
    $wrapper_classes[] = $attributes['className'];
}

// Get block wrapper attributes
$wrapper_attributes = get_block_wrapper_attributes(array(
    'class' => implode(' ', $wrapper_classes),
    'style' => !empty($inline_styles) ? implode('; ', $inline_styles) : '',
));
?>

<div <?php echo $wrapper_attributes; ?>>
    <?php if (!empty($title)): ?>
        <h3 class="veil-mail-signup__title"><?php echo esc_html($title); ?></h3>
    <?php endif; ?>

    <?php if (!empty($description)): ?>
        <p class="veil-mail-signup__description"><?php echo esc_html($description); ?></p>
    <?php endif; ?>

    <form
        id="<?php echo esc_attr($form_id); ?>"
        class="veil-mail-signup__form"
        data-audience="<?php echo esc_attr($audience_id); ?>"
        data-success="<?php echo esc_attr($success_message); ?>"
    >
        <?php wp_nonce_field('veil_mail_signup', 'veil_mail_signup_nonce'); ?>

        <?php if ($show_name_field): ?>
            <div class="veil-mail-signup__field">
                <label for="<?php echo esc_attr($form_id); ?>-name" class="screen-reader-text">
                    <?php esc_html_e('Name', 'veil-mail'); ?>
                </label>
                <input
                    type="text"
                    id="<?php echo esc_attr($form_id); ?>-name"
                    name="name"
                    class="veil-mail-signup__input veil-mail-signup__input--name"
                    placeholder="<?php echo esc_attr($name_placeholder); ?>"
                />
            </div>
        <?php endif; ?>

        <div class="veil-mail-signup__field veil-mail-signup__field--email">
            <label for="<?php echo esc_attr($form_id); ?>-email" class="screen-reader-text">
                <?php esc_html_e('Email', 'veil-mail'); ?>
            </label>
            <input
                type="email"
                id="<?php echo esc_attr($form_id); ?>-email"
                name="email"
                class="veil-mail-signup__input veil-mail-signup__input--email"
                placeholder="<?php echo esc_attr($email_placeholder); ?>"
                required
            />
        </div>

        <button
            type="submit"
            class="veil-mail-signup__button"
            style="<?php echo esc_attr(implode('; ', $button_styles)); ?>"
        >
            <span class="veil-mail-signup__button-text"><?php echo esc_html($button_text); ?></span>
            <span class="veil-mail-signup__spinner" style="display: none;">
                <svg class="veil-mail-signup__spinner-icon" viewBox="0 0 24 24" width="18" height="18">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round" stroke-dasharray="31.4 31.4">
                        <animateTransform attributeName="transform" type="rotate" dur="1s" from="0 12 12" to="360 12 12" repeatCount="indefinite"/>
                    </circle>
                </svg>
            </span>
        </button>

        <div class="veil-mail-signup__message" style="display: none;"></div>
    </form>
</div>

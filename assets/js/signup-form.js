/**
 * Veil Mail Newsletter Signup Form Handler
 *
 * @package VeilMail
 */

(function() {
    'use strict';

    /**
     * Initialize all signup forms on the page
     */
    function initSignupForms() {
        var forms = document.querySelectorAll('.veil-mail-signup__form');
        forms.forEach(function(form) {
            form.addEventListener('submit', handleSubmit);
        });
    }

    /**
     * Handle form submission
     *
     * @param {Event} event Form submit event
     */
    function handleSubmit(event) {
        event.preventDefault();

        var form = event.target;
        var button = form.querySelector('.veil-mail-signup__button');
        var buttonText = button.querySelector('.veil-mail-signup__button-text');
        var spinner = button.querySelector('.veil-mail-signup__spinner');
        var messageEl = form.querySelector('.veil-mail-signup__message');

        // Get form data
        var emailInput = form.querySelector('.veil-mail-signup__input--email');
        var nameInput = form.querySelector('.veil-mail-signup__input--name');
        var nonceInput = form.querySelector('[name="veil_mail_signup_nonce"]');

        var email = emailInput ? emailInput.value.trim() : '';
        var name = nameInput ? nameInput.value.trim() : '';
        var audienceId = form.dataset.audience;
        var successMessage = form.dataset.success || 'Thanks for subscribing!';
        var nonce = nonceInput ? nonceInput.value : '';

        // Validate email
        if (!email || !isValidEmail(email)) {
            showMessage(messageEl, 'Please enter a valid email address.', 'error');
            return;
        }

        // Show loading state
        button.disabled = true;
        if (buttonText) buttonText.style.display = 'none';
        if (spinner) spinner.style.display = 'inline-flex';
        hideMessage(messageEl);

        // Build request data
        var data = new FormData();
        data.append('action', 'veil_mail_signup');
        data.append('nonce', nonce);
        data.append('email', email);
        if (name) data.append('name', name);
        if (audienceId) data.append('audience_id', audienceId);

        // Submit form via AJAX
        fetch(veilMailSignup.ajaxUrl, {
            method: 'POST',
            body: data,
            credentials: 'same-origin'
        })
        .then(function(response) {
            return response.json();
        })
        .then(function(result) {
            if (result.success) {
                showMessage(messageEl, successMessage, 'success');
                form.reset();

                // Fire success event for analytics tracking
                if (typeof window.CustomEvent === 'function') {
                    var successEvent = new CustomEvent('veilmail:signup:success', {
                        detail: { email: email, audienceId: audienceId }
                    });
                    document.dispatchEvent(successEvent);
                }
            } else {
                showMessage(messageEl, result.data || 'Something went wrong. Please try again.', 'error');
            }
        })
        .catch(function() {
            showMessage(messageEl, 'Unable to connect. Please try again later.', 'error');
        })
        .finally(function() {
            // Reset button state
            button.disabled = false;
            if (buttonText) buttonText.style.display = 'inline';
            if (spinner) spinner.style.display = 'none';
        });
    }

    /**
     * Validate email address
     *
     * @param {string} email Email to validate
     * @return {boolean} True if valid
     */
    function isValidEmail(email) {
        var pattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return pattern.test(email);
    }

    /**
     * Show message to user
     *
     * @param {Element} el Message element
     * @param {string} text Message text
     * @param {string} type 'success' or 'error'
     */
    function showMessage(el, text, type) {
        if (!el) return;
        el.textContent = text;
        el.className = 'veil-mail-signup__message veil-mail-signup__message--' + type;
        el.style.display = 'block';
    }

    /**
     * Hide message
     *
     * @param {Element} el Message element
     */
    function hideMessage(el) {
        if (!el) return;
        el.style.display = 'none';
        el.textContent = '';
        el.className = 'veil-mail-signup__message';
    }

    // Initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSignupForms);
    } else {
        initSignupForms();
    }

})();

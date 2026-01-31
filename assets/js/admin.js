/**
 * Veil Mail Admin JavaScript
 *
 * @package VeilMail
 */

(function($) {
    'use strict';

    /**
     * Template Preview Modal
     */
    var TemplatePreview = {
        modal: null,
        currentTab: 'html',

        init: function() {
            this.modal = $('#veil-mail-template-preview-modal');
            if (!this.modal.length) {
                return;
            }

            this.bindEvents();
        },

        bindEvents: function() {
            var self = this;

            // Preview button clicks
            $(document).on('click', '.veil-mail-preview-btn', function(e) {
                e.preventDefault();
                var templateId = $(this).data('template-id');
                if (!templateId) {
                    // Try to get from associated select
                    var select = $(this).siblings('select').first();
                    if (!select.length) {
                        select = $(this).parent().find('select').first();
                    }
                    templateId = select.val();
                }
                if (templateId) {
                    self.open(templateId);
                } else {
                    alert(veilMailAdmin.strings.noTemplateSelected);
                }
            });

            // Close button
            this.modal.on('click', '.veil-mail-modal-close', function() {
                self.close();
            });

            // Overlay click
            this.modal.on('click', '.veil-mail-modal-overlay', function() {
                self.close();
            });

            // Tab switching
            this.modal.on('click', '.veil-mail-tab', function() {
                var tab = $(this).data('tab');
                self.switchTab(tab);
            });

            // Escape key
            $(document).on('keydown', function(e) {
                if (e.key === 'Escape' && self.modal.is(':visible')) {
                    self.close();
                }
            });
        },

        open: function(templateId) {
            var self = this;

            // Show modal and loading state
            this.modal.show();
            this.showLoading();

            // Fetch template data
            $.ajax({
                url: veilMailAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'veil_mail_preview_template',
                    nonce: veilMailAdmin.nonce,
                    template_id: templateId
                },
                success: function(response) {
                    if (response.success) {
                        self.renderPreview(response.data);
                    } else {
                        self.showError(response.data || veilMailAdmin.strings.previewError);
                    }
                },
                error: function() {
                    self.showError(veilMailAdmin.strings.previewError);
                }
            });
        },

        close: function() {
            this.modal.hide();
            this.reset();
        },

        showLoading: function() {
            this.modal.find('.veil-mail-modal-loading').show();
            this.modal.find('.veil-mail-preview-subject').hide();
            this.modal.find('.veil-mail-preview-panel').hide();
        },

        hideLoading: function() {
            this.modal.find('.veil-mail-modal-loading').hide();
        },

        showError: function(message) {
            this.hideLoading();
            this.modal.find('.veil-mail-modal-body').html(
                '<div class="veil-mail-notice veil-mail-notice--error">' +
                '<span class="dashicons dashicons-warning"></span>' +
                '<span>' + message + '</span>' +
                '</div>'
            );
        },

        renderPreview: function(data) {
            this.hideLoading();

            // Update title
            this.modal.find('#veil-mail-template-preview-title').text(data.name);

            // Update subject
            if (data.subject) {
                this.modal.find('#veil-mail-preview-subject-text').text(data.subject);
                this.modal.find('.veil-mail-preview-subject').show();
            }

            // Render HTML preview in iframe
            var iframe = document.getElementById('veil-mail-preview-iframe');
            if (iframe && data.html) {
                var iframeDoc = iframe.contentDocument || iframe.contentWindow.document;
                iframeDoc.open();
                iframeDoc.write(data.html);
                iframeDoc.close();
            }

            // Render text preview
            this.modal.find('#veil-mail-preview-text-content').text(data.text || '(No plain text version)');

            // Show current tab
            this.switchTab(this.currentTab);
        },

        switchTab: function(tab) {
            this.currentTab = tab;

            // Update tab buttons
            this.modal.find('.veil-mail-tab').removeClass('active');
            this.modal.find('.veil-mail-tab[data-tab="' + tab + '"]').addClass('active');

            // Show/hide panels
            this.modal.find('.veil-mail-preview-panel').hide();
            this.modal.find('#veil-mail-preview-' + tab).show();
        },

        reset: function() {
            this.currentTab = 'html';
            this.modal.find('.veil-mail-modal-loading').show();
            this.modal.find('.veil-mail-preview-subject').hide();
            this.modal.find('.veil-mail-preview-panel').hide();
            this.modal.find('#veil-mail-template-preview-title').text('Template Preview');
            this.modal.find('.veil-mail-tab').removeClass('active');
            this.modal.find('.veil-mail-tab[data-tab="html"]').addClass('active');
        }
    };

    /**
     * API Connection Test
     */
    var ConnectionTest = {
        init: function() {
            var self = this;

            $('#veil-mail-test-connection').on('click', function() {
                self.test();
            });
        },

        test: function() {
            var $button = $('#veil-mail-test-connection');
            var $status = $('#veil-mail-connection-status');
            var apiKey = $('input[name="veil_mail_settings[api_key]"]').val();

            if (!apiKey) {
                $status.html('<span style="color: #d63638;">API key is required.</span>');
                return;
            }

            $button.prop('disabled', true);
            $status.html('<span class="spinner is-active" style="float: none;"></span> ' + veilMailAdmin.strings.testing);

            $.ajax({
                url: veilMailAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'veil_mail_test_connection',
                    nonce: veilMailAdmin.nonce,
                    api_key: apiKey
                },
                success: function(response) {
                    if (response.success) {
                        $status.html('<span style="color: #46b450;">' + veilMailAdmin.strings.success + '</span>');
                    } else {
                        $status.html('<span style="color: #d63638;">' + veilMailAdmin.strings.error + ' ' + response.data + '</span>');
                    }
                },
                error: function() {
                    $status.html('<span style="color: #d63638;">' + veilMailAdmin.strings.error + ' Network error</span>');
                },
                complete: function() {
                    $button.prop('disabled', false);
                }
            });
        }
    };

    /**
     * Test Email Send
     */
    var TestEmail = {
        init: function() {
            var self = this;

            $('#veil-mail-send-test').on('click', function() {
                self.send();
            });
        },

        send: function() {
            var $button = $('#veil-mail-send-test');
            var $status = $('#veil-mail-send-status');
            var email = $('#veil-mail-test-email').val();

            if (!email) {
                $status.html('<span style="color: #d63638;">Email address is required.</span>');
                return;
            }

            $button.prop('disabled', true);
            $status.html('<span class="spinner is-active" style="float: none;"></span> ' + veilMailAdmin.strings.sending);

            $.ajax({
                url: veilMailAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'veil_mail_send_test',
                    nonce: veilMailAdmin.nonce,
                    email: email
                },
                success: function(response) {
                    if (response.success) {
                        $status.html('<span style="color: #46b450;">' + veilMailAdmin.strings.sent + '</span>');
                    } else {
                        $status.html('<span style="color: #d63638;">' + veilMailAdmin.strings.sendError + ' ' + response.data + '</span>');
                    }
                },
                error: function() {
                    $status.html('<span style="color: #d63638;">' + veilMailAdmin.strings.sendError + ' Network error</span>');
                },
                complete: function() {
                    $button.prop('disabled', false);
                }
            });
        }
    };

    /**
     * Email Log Export
     */
    var EmailLogExport = {
        init: function() {
            $('#veil-mail-export-csv').on('click', function(e) {
                // Let form submit naturally with export=csv parameter
            });
        }
    };

    /**
     * Initialize on document ready
     */
    $(document).ready(function() {
        TemplatePreview.init();
        ConnectionTest.init();
        TestEmail.init();
        EmailLogExport.init();
    });

})(jQuery);

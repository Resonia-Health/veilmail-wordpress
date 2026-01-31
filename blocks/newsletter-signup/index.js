/**
 * Veil Mail Newsletter Signup Block
 *
 * @package VeilMail
 */

(function(wp) {
    const { registerBlockType } = wp.blocks;
    const { useBlockProps, InspectorControls, PanelColorSettings } = wp.blockEditor;
    const {
        PanelBody,
        TextControl,
        TextareaControl,
        ToggleControl,
        SelectControl,
        Placeholder,
        Spinner
    } = wp.components;
    const { useState, useEffect } = wp.element;
    const { __ } = wp.i18n;

    // Block icon
    const blockIcon = wp.element.createElement(
        'svg',
        { viewBox: '0 0 24 24', width: 24, height: 24 },
        wp.element.createElement('path', {
            fill: 'currentColor',
            d: 'M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z'
        })
    );

    /**
     * Edit Component
     */
    function EditComponent({ attributes, setAttributes }) {
        const {
            audienceId,
            title,
            description,
            buttonText,
            successMessage,
            showNameField,
            namePlaceholder,
            emailPlaceholder,
            alignment,
            style,
            backgroundColor,
            textColor,
            buttonColor,
            buttonTextColor
        } = attributes;

        const [audiences, setAudiences] = useState([]);
        const [loading, setLoading] = useState(true);

        // Fetch audiences on mount
        useEffect(function() {
            if (typeof veilMailBlock !== 'undefined' && veilMailBlock.audiences) {
                setAudiences(veilMailBlock.audiences);
                setLoading(false);
            } else {
                // Fallback: fetch via REST API
                wp.apiFetch({ path: '/veil-mail/v1/audiences' })
                    .then(function(response) {
                        setAudiences(response.data || []);
                        setLoading(false);
                    })
                    .catch(function() {
                        setLoading(false);
                    });
            }
        }, []);

        const blockProps = useBlockProps({
            className: 'veil-mail-signup veil-mail-signup--' + style + ' veil-mail-signup--align-' + alignment,
            style: {
                backgroundColor: backgroundColor || undefined,
                color: textColor || undefined
            }
        });

        // Build audience options
        const audienceOptions = [
            { value: '', label: __('— Select Audience —', 'veil-mail') }
        ];
        audiences.forEach(function(audience) {
            audienceOptions.push({
                value: audience.id,
                label: audience.name
            });
        });

        return wp.element.createElement(
            wp.element.Fragment,
            null,
            // Inspector Controls (Sidebar)
            wp.element.createElement(
                InspectorControls,
                null,
                // Audience Settings
                wp.element.createElement(
                    PanelBody,
                    { title: __('Audience Settings', 'veil-mail'), initialOpen: true },
                    loading
                        ? wp.element.createElement(Spinner, null)
                        : wp.element.createElement(
                            SelectControl,
                            {
                                label: __('Target Audience', 'veil-mail'),
                                value: audienceId,
                                options: audienceOptions,
                                onChange: function(value) { setAttributes({ audienceId: value }); },
                                help: __('Subscribers will be added to this audience.', 'veil-mail')
                            }
                        )
                ),
                // Content Settings
                wp.element.createElement(
                    PanelBody,
                    { title: __('Content', 'veil-mail'), initialOpen: true },
                    wp.element.createElement(
                        TextControl,
                        {
                            label: __('Title', 'veil-mail'),
                            value: title,
                            onChange: function(value) { setAttributes({ title: value }); }
                        }
                    ),
                    wp.element.createElement(
                        TextareaControl,
                        {
                            label: __('Description', 'veil-mail'),
                            value: description,
                            onChange: function(value) { setAttributes({ description: value }); }
                        }
                    ),
                    wp.element.createElement(
                        TextControl,
                        {
                            label: __('Button Text', 'veil-mail'),
                            value: buttonText,
                            onChange: function(value) { setAttributes({ buttonText: value }); }
                        }
                    ),
                    wp.element.createElement(
                        TextControl,
                        {
                            label: __('Success Message', 'veil-mail'),
                            value: successMessage,
                            onChange: function(value) { setAttributes({ successMessage: value }); }
                        }
                    )
                ),
                // Form Fields
                wp.element.createElement(
                    PanelBody,
                    { title: __('Form Fields', 'veil-mail'), initialOpen: false },
                    wp.element.createElement(
                        ToggleControl,
                        {
                            label: __('Show Name Field', 'veil-mail'),
                            checked: showNameField,
                            onChange: function(value) { setAttributes({ showNameField: value }); }
                        }
                    ),
                    showNameField && wp.element.createElement(
                        TextControl,
                        {
                            label: __('Name Placeholder', 'veil-mail'),
                            value: namePlaceholder,
                            onChange: function(value) { setAttributes({ namePlaceholder: value }); }
                        }
                    ),
                    wp.element.createElement(
                        TextControl,
                        {
                            label: __('Email Placeholder', 'veil-mail'),
                            value: emailPlaceholder,
                            onChange: function(value) { setAttributes({ emailPlaceholder: value }); }
                        }
                    )
                ),
                // Style Settings
                wp.element.createElement(
                    PanelBody,
                    { title: __('Style', 'veil-mail'), initialOpen: false },
                    wp.element.createElement(
                        SelectControl,
                        {
                            label: __('Layout Style', 'veil-mail'),
                            value: style,
                            options: [
                                { value: 'default', label: __('Default', 'veil-mail') },
                                { value: 'inline', label: __('Inline', 'veil-mail') },
                                { value: 'card', label: __('Card', 'veil-mail') },
                                { value: 'minimal', label: __('Minimal', 'veil-mail') }
                            ],
                            onChange: function(value) { setAttributes({ style: value }); }
                        }
                    ),
                    wp.element.createElement(
                        SelectControl,
                        {
                            label: __('Alignment', 'veil-mail'),
                            value: alignment,
                            options: [
                                { value: 'left', label: __('Left', 'veil-mail') },
                                { value: 'center', label: __('Center', 'veil-mail') },
                                { value: 'right', label: __('Right', 'veil-mail') }
                            ],
                            onChange: function(value) { setAttributes({ alignment: value }); }
                        }
                    )
                ),
                // Color Settings
                wp.element.createElement(
                    PanelColorSettings,
                    {
                        title: __('Colors', 'veil-mail'),
                        initialOpen: false,
                        colorSettings: [
                            {
                                value: backgroundColor,
                                onChange: function(value) { setAttributes({ backgroundColor: value }); },
                                label: __('Background', 'veil-mail')
                            },
                            {
                                value: textColor,
                                onChange: function(value) { setAttributes({ textColor: value }); },
                                label: __('Text', 'veil-mail')
                            },
                            {
                                value: buttonColor,
                                onChange: function(value) { setAttributes({ buttonColor: value }); },
                                label: __('Button Background', 'veil-mail')
                            },
                            {
                                value: buttonTextColor,
                                onChange: function(value) { setAttributes({ buttonTextColor: value }); },
                                label: __('Button Text', 'veil-mail')
                            }
                        ]
                    }
                )
            ),
            // Block Preview
            wp.element.createElement(
                'div',
                blockProps,
                // Show placeholder if no audience selected
                !audienceId && wp.element.createElement(
                    Placeholder,
                    {
                        icon: blockIcon,
                        label: __('Newsletter Signup', 'veil-mail'),
                        instructions: __('Select an audience in the block settings to start collecting subscribers.', 'veil-mail')
                    }
                ),
                // Show preview when audience is selected
                audienceId && wp.element.createElement(
                    wp.element.Fragment,
                    null,
                    title && wp.element.createElement(
                        'h3',
                        { className: 'veil-mail-signup__title' },
                        title
                    ),
                    description && wp.element.createElement(
                        'p',
                        { className: 'veil-mail-signup__description' },
                        description
                    ),
                    wp.element.createElement(
                        'div',
                        { className: 'veil-mail-signup__form veil-mail-signup__form--preview' },
                        showNameField && wp.element.createElement(
                            'div',
                            { className: 'veil-mail-signup__field' },
                            wp.element.createElement(
                                'input',
                                {
                                    type: 'text',
                                    className: 'veil-mail-signup__input veil-mail-signup__input--name',
                                    placeholder: namePlaceholder,
                                    disabled: true
                                }
                            )
                        ),
                        wp.element.createElement(
                            'div',
                            { className: 'veil-mail-signup__field veil-mail-signup__field--email' },
                            wp.element.createElement(
                                'input',
                                {
                                    type: 'email',
                                    className: 'veil-mail-signup__input veil-mail-signup__input--email',
                                    placeholder: emailPlaceholder,
                                    disabled: true
                                }
                            )
                        ),
                        wp.element.createElement(
                            'button',
                            {
                                type: 'button',
                                className: 'veil-mail-signup__button',
                                style: {
                                    backgroundColor: buttonColor || '#6366f1',
                                    color: buttonTextColor || '#ffffff'
                                },
                                disabled: true
                            },
                            buttonText
                        )
                    )
                )
            )
        );
    }

    // Register block
    registerBlockType('veil-mail/newsletter-signup', {
        edit: EditComponent,
        save: function() {
            // Server-side rendered
            return null;
        }
    });

})(window.wp);

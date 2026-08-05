( function () {
    'use strict';

    function selectOnFocus( snippet )
    {
        snippet.addEventListener(
            'focus', function () {
                snippet.select(); }
        );
        snippet.addEventListener(
            'click', function () {
                snippet.select(); }
        );
    }

    function copyTextToClipboard( text )
    {
        if (navigator.clipboard && navigator.clipboard.writeText ) {
            return navigator.clipboard.writeText(text);
        }
        return Promise.reject(new Error('Clipboard API is not available'));
    }

    function installCopyButtons()
    {
        var buttons = document.querySelectorAll('.ga_connector_copy_button');
        if (! buttons.length ) {
            return;
        }
        buttons.forEach(
            function ( button ) {
                var targetSel    = button.getAttribute('data-copy-target');
                var labelEl      = button.querySelector('.ga_connector_copy_button_label');
                var defaultLabel = button.getAttribute('data-copy-label') || 'Copy';
                var copiedLabel  = button.getAttribute('data-copied-label') || 'Copied!';
                var resetTimer   = null;

                button.addEventListener(
                    'click', function () {
                        var target = targetSel ? document.querySelector(targetSel) : null;
                        if (! target ) {
                            return;
                        }
                        copyTextToClipboard(target.value).then(
                            function () {
                                button.classList.add('is-copied');
                                if (labelEl ) {
                                    labelEl.textContent = copiedLabel;
                                }
                                if (resetTimer ) {
                                    window.clearTimeout(resetTimer);
                                }
                                resetTimer = window.setTimeout(
                                    function () {
                                        button.classList.remove('is-copied');
                                        if (labelEl ) {
                                             labelEl.textContent = defaultLabel;
                                        }
                                    }, 1500 
                                );
                            } 
                        ).catch(
                            function () {
                                target.focus();
                                target.select();
                            } 
                        );
                    } 
                );
            } 
        );
    }

    function installEndpointToggle( row )
    {
        if (! row ) {
            return;
        }
        var radios = row.querySelectorAll('input[type="radio"][name$="[api_base_mode]"]');
        var custom = row.querySelector('.ga_connector_custom_url');
        if (! custom || ! radios.length ) {
            return;
        }

        function sync()
        {
            var checked = row.querySelector('input[type="radio"][name$="[api_base_mode]"]:checked');
            if (checked && checked.value === 'custom' ) {
                custom.classList.add('is-visible');
            } else {
                custom.classList.remove('is-visible');
            }
        }

        radios.forEach(
            function ( radio ) {
                radio.addEventListener('change', sync);
            } 
        );

        sync();
    }

    function installRevealButtons()
    {
        var buttons = document.querySelectorAll('.ga_connector_reveal_button');
        if (! buttons.length ) {
            return;
        }
        buttons.forEach(
            function ( button ) {
                var targetSel = button.getAttribute('data-target');
                var target    = targetSel ? document.querySelector(targetSel) : null;
                if (! target ) {
                    return;
                }
                var icon      = button.querySelector('.dashicons');
                var label     = button.querySelector('.ga_connector_reveal_label');
                var showLabel = button.getAttribute('data-show-label') || 'Show';
                var hideLabel = button.getAttribute('data-hide-label') || 'Hide';

                button.addEventListener(
                    'click', function () {
                        var revealed   = target.getAttribute('type') === 'text';
                        var realValue  = target.getAttribute('data-real-value');
                        var maskedValue = target.getAttribute('data-masked-value');
                        target.setAttribute('type', revealed ? 'password' : 'text');
                        if (realValue ) {
                            // Only swap when the input still holds one of the placeholder values,
                            // so a user-entered key isn't clobbered.
                            if (! revealed && target.value === maskedValue ) {
                                 target.value = realValue;
                            } else if (revealed && target.value === realValue ) {
                                target.value = maskedValue;
                            }
                        }
                        button.setAttribute('aria-pressed', revealed ? 'false' : 'true');
                        button.setAttribute('title', revealed ? showLabel : hideLabel);
                        if (label ) {
                            label.textContent = revealed ? showLabel : hideLabel;
                        }
                        if (icon ) {
                              icon.classList.toggle('dashicons-visibility', revealed);
                              icon.classList.toggle('dashicons-hidden', ! revealed);
                        }
                    } 
                );
            } 
        );
    }

    function normalizeDomain( value )
    {
        var domain = String(value || '').trim();
        if (! domain ) {
            return '';
        }
        // Strip a scheme if present.
        domain = domain.replace(/^[a-z][a-z0-9+.-]*:\/\//i, '');
        // Drop credentials (user:pass@host).
        domain = domain.replace(/^[^@/]*@/, '');
        // Cut anything from the first path/query/hash separator.
        domain = domain.replace(/[/?#].*$/, '');
        domain = domain.toLowerCase().trim();
        // Drop a port.
        domain = domain.replace(/:\d+$/, '');
        // Drop a leading www.
        domain = domain.replace(/^www\./, '');
        return domain;
    }

    function installDomainPills()
    {
        var container = document.querySelector('.ga_connector_domains');
        if (! container ) {
            return;
        }
        var source = container.querySelector('.ga_connector_domains_source');
        if (! source ) {
            return;
        }

        var placeholder = container.getAttribute('data-input-placeholder') || '';
        var removeTpl   = container.getAttribute('data-remove-label') || 'Remove %s';
        var domains     = [];

        source.value.split(/\r\n|\r|\n/).forEach(
            function ( line ) {
                var domain = normalizeDomain(line);
                if (domain && domains.indexOf(domain) === -1 ) {
                    domains.push(domain);
                }
            } 
        );

        source.classList.add('is-enhanced');
        source.setAttribute('tabindex', '-1');
        source.setAttribute('aria-hidden', 'true');

        var field = document.createElement('div');
        field.className = 'ga_connector_pill_field';

        var input = document.createElement('input');
        input.type = 'text';
        input.className = 'ga_connector_pill_input';
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('autocapitalize', 'none');
        input.setAttribute('spellcheck', 'false');
        if (placeholder ) {
            input.setAttribute('placeholder', placeholder);
        }

        container.insertBefore(field, source);

        function syncSource()
        {
            source.value = domains.join('\n');
        }

        function render()
        {
            // Remove existing pills (everything before the input).
            Array.prototype.slice.call(field.querySelectorAll('.ga_connector_pill')).forEach(
                function ( pill ) {
                    field.removeChild(pill);
                } 
            );

            domains.forEach(
                function ( domain ) {
                    var pill = document.createElement('span');
                    pill.className = 'ga_connector_pill';

                    var label = document.createElement('span');
                    label.className = 'ga_connector_pill_label';
                    label.textContent = domain;
                    pill.appendChild(label);

                    var remove = document.createElement('button');
                    remove.type = 'button';
                    remove.className = 'ga_connector_pill_remove';
                    remove.setAttribute('aria-label', removeTpl.replace('%s', domain));
                    remove.innerHTML = '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>';
                    remove.addEventListener(
                        'click', function () {
                            var index = domains.indexOf(domain);
                            if (index !== -1 ) {
                                 domains.splice(index, 1);
                                 syncSource();
                                 render();
                            }
                            input.focus();
                        } 
                    );
                    pill.appendChild(remove);

                    field.insertBefore(pill, input);
                } 
            );
        }

        function addDomains( raw )
        {
            var added = false;
            String(raw || '').split(/[\s,]+/).forEach(
                function ( token ) {
                    var domain = normalizeDomain(token);
                    if (domain && domains.indexOf(domain) === -1 ) {
                            domains.push(domain);
                            added = true;
                    }
                } 
            );
            if (added ) {
                syncSource();
                render();
            }
        }

        function commitInput()
        {
            if (input.value.trim() ) {
                addDomains(input.value);
                input.value = '';
            }
        }

        input.addEventListener(
            'keydown', function ( event ) {
                if (event.key === 'Enter' || event.key === ',' ) {
                    event.preventDefault();
                    commitInput();
                } else if (event.key === 'Tab' && input.value.trim() ) {
                      commitInput();
                } else if (event.key === 'Backspace' && ! input.value && domains.length ) {
                    domains.pop();
                    syncSource();
                    render();
                }
            } 
        );

        input.addEventListener('blur', commitInput);

        input.addEventListener(
            'paste', function ( event ) {
                var text = ( event.clipboardData || window.clipboardData ).getData('text');
                if (text && /[\s,]/.test(text) ) {
                    event.preventDefault();
                    addDomains(text);
                    input.value = '';
                }
            } 
        );

        field.appendChild(input);
        field.addEventListener(
            'click', function ( event ) {
                if (event.target === field ) {
                    input.focus();
                }
            } 
        );

        render();
    }

    function installManualToggle()
    {
        var checkbox  = document.querySelector('.ga_connector_manual_toggle');
        var container = document.querySelector('.ga_connector_manual_snippet');
        if (! checkbox ) {
            return;
        }
        function sync()
        {
            if (container ) {
                container.classList.toggle('is-visible', checkbox.checked);
            }
        }
        checkbox.addEventListener('change', sync);
        sync();
    }

    document.addEventListener(
        'DOMContentLoaded', function () {
            var snippet = document.querySelector('.ga_connector_snippet');
            if (snippet ) {
                selectOnFocus(snippet);
            }

            installManualToggle();
            installCopyButtons();
            installRevealButtons();
            installDomainPills();

            var row = document.querySelector('.ga_connector_endpoint_row');

            if (row ) {
                installEndpointToggle(row);
            }
        } 
    );
} )();

/*
 * SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * In-editor floating AI Chat drawer for Gutenberg Block Editor and Elementor Editor.
 */
(function () {
    var cfg = window.wppilotEditorChat;
    if (!cfg || !cfg.root || !cfg.nonce) {
        return;
    }

    var strings = cfg.strings || {};
    var state = {
        open: false,
        busy: false,
        sessionId: null,
        session: null,
        modelsLoaded: false,
        providers: [],
        selectedProvider: '',
        selectedModel: '',
        consented: Boolean(cfg.consented),
        error: ''
    };

    function getLiveContext() {
        var postId = Number(cfg.postId || 0);
        var builder = cfg.builder === 'elementor' ? 'elementor' : 'gutenberg';

        try {
            if (builder === 'gutenberg' && window.wp && window.wp.data && window.wp.data.select) {
                var editor = window.wp.data.select('core/editor');
                if (editor && typeof editor.getCurrentPostId === 'function') {
                    var wpPostId = Number(editor.getCurrentPostId() || 0);
                    if (wpPostId > 0) {
                        postId = wpPostId;
                    }
                }
            } else if (builder === 'elementor' && window.elementor && window.elementor.config && window.elementor.config.document) {
                var elPostId = Number(window.elementor.config.document.id || 0);
                if (elPostId > 0) {
                    postId = elPostId;
                }
            }
        } catch (e) {
            // Keep server-derived postId fallback.
        }

        return {
            post_id: postId,
            builder: builder
        };
    }

    function api(path, method, body) {
        var opts = {
            method: method || 'GET',
            headers: {
                'X-WP-Nonce': cfg.nonce,
                'Content-Type': 'application/json'
            },
            credentials: 'same-origin'
        };
        if (body !== undefined) {
            opts.body = JSON.stringify(body);
        }
        return fetch(cfg.root + path, opts).then(function (res) {
            return res.json().catch(function () {
                return {};
            }).then(function (data) {
                if (!res.ok) {
                    var msg = (data && data.message) ? data.message : ('HTTP ' + res.status);
                    var err = new Error(msg);
                    err.code = data && data.code ? data.code : '';
                    throw err;
                }
                return data;
            });
        });
    }

    function el(tag, attrs, text) {
        var node = document.createElement(tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                if (k === 'className') {
                    node.className = attrs[k];
                } else {
                    node.setAttribute(k, attrs[k]);
                }
            });
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    var launcher = el('button', {
        type: 'button',
        className: 'wppilot-ed-chat-launcher',
        'aria-expanded': 'false',
        'aria-controls': 'wppilot-ed-chat-drawer'
    });
    launcher.appendChild(el('span', { className: 'wppilot-ed-chat-launcher__dot', 'aria-hidden': 'true' }));
    launcher.appendChild(el('span', null, strings.toggleLabel || 'AI Chat'));

    var drawer = el('aside', {
        id: 'wppilot-ed-chat-drawer',
        className: 'wppilot-ed-chat-drawer',
        role: 'dialog',
        'aria-label': strings.title || 'GoBuildWP AI Chat',
        hidden: 'hidden'
    });

    var header = el('div', { className: 'wppilot-ed-chat-header' });
    var titleWrap = el('div', { style: 'display:flex;align-items:center;gap:8px;min-width:0;' });
    titleWrap.appendChild(el('h2', { className: 'wppilot-ed-chat-header__title' }, strings.title || 'GoBuildWP AI Chat'));
    var ctx = getLiveContext();
    var ctxLabel = ctx.builder + (ctx.post_id > 0 ? ' #' + ctx.post_id : '');
    var ctxBadge = el('span', { className: 'wppilot-ed-chat-header__meta' }, ctxLabel);
    titleWrap.appendChild(ctxBadge);

    var headActions = el('div', { className: 'wppilot-ed-chat-header__actions' });
    var newBtn = el('button', { type: 'button', className: 'wppilot-ed-chat-btn-ghost' }, strings.newChat || 'New');
    var fullLink = cfg.chatUrl
        ? el('a', { href: cfg.chatUrl, target: '_blank', rel: 'noopener noreferrer', className: 'wppilot-ed-chat-btn-ghost' }, strings.openFullChat || 'Full Chat')
        : null;
    var closeBtn = el('button', {
        type: 'button',
        className: 'wppilot-ed-chat-btn-ghost',
        'aria-label': strings.close || 'Close AI Chat'
    }, '×');

    headActions.appendChild(newBtn);
    if (fullLink) {
        headActions.appendChild(fullLink);
    }
    headActions.appendChild(closeBtn);
    header.appendChild(titleWrap);
    header.appendChild(headActions);

    var toolbar = el('div', { className: 'wppilot-ed-chat-toolbar' });
    var modelSelect = el('select', { className: 'wppilot-ed-chat-select', 'aria-label': 'AI Model' });
    var refreshBtn = el('button', { type: 'button', className: 'wppilot-ed-chat-btn-ghost' }, strings.refreshModels || 'Refresh models');
    toolbar.appendChild(modelSelect);
    toolbar.appendChild(refreshBtn);

    var messagesBox = el('div', { className: 'wppilot-ed-chat-messages', 'aria-live': 'polite' });

    var composer = el('form', { className: 'wppilot-ed-chat-composer' });
    var textarea = el('textarea', {
        className: 'wppilot-ed-chat-input',
        rows: '2',
        placeholder: strings.placeholder || 'Ask GoBuildWP to inspect or edit this page…'
    });
    var sendBtn = el('button', { type: 'submit', className: 'wppilot-ed-chat-btn-primary' }, strings.send || 'Send');
    composer.appendChild(textarea);
    composer.appendChild(sendBtn);

    drawer.appendChild(header);
    drawer.appendChild(toolbar);
    drawer.appendChild(messagesBox);
    drawer.appendChild(composer);

    function hasConfiguredModels() {
        return state.providers.some(function (p) {
            return p.configured && Array.isArray(p.models) && p.models.length > 0;
        });
    }

    function populateModelSelect(catalog) {
        state.providers = Array.isArray(catalog && catalog.providers) ? catalog.providers : [];
        modelSelect.innerHTML = '';

        var defProvider = catalog && catalog.default ? catalog.default.provider : '';
        var defModel = catalog && catalog.default ? catalog.default.model : '';

        state.providers.forEach(function (provider) {
            if (!provider.configured || !Array.isArray(provider.models) || provider.models.length === 0) {
                return;
            }
            var group = el('optgroup', { label: provider.name || provider.id });
            provider.models.forEach(function (m) {
                var val = provider.id + '::' + m.id;
                var opt = el('option', { value: val }, m.name || m.id);
                if (provider.id === defProvider && m.id === defModel) {
                    opt.selected = true;
                    state.selectedProvider = provider.id;
                    state.selectedModel = m.id;
                }
                group.appendChild(opt);
            });
            modelSelect.appendChild(group);
        });

        if ((!state.selectedProvider || !state.selectedModel) && modelSelect.options.length > 0) {
            modelSelect.selectedIndex = 0;
            var parts = modelSelect.value.split('::');
            state.selectedProvider = parts[0] || '';
            state.selectedModel = parts.slice(1).join('::');
        }
    }

    function loadModels(forceRefresh) {
        var path = forceRefresh ? '/chat/models/refresh' : '/chat/models';
        var method = forceRefresh ? 'POST' : 'GET';
        refreshBtn.disabled = true;
        return api(path, method, forceRefresh ? {} : undefined)
            .then(function (catalog) {
                state.modelsLoaded = true;
                state.error = '';
                populateModelSelect(catalog);
                render();
            })
            .catch(function (err) {
                state.modelsLoaded = true;
                state.providers = [];
                state.error = err && err.message ? err.message : '';
                render();
            })
            .finally(function () {
                refreshBtn.disabled = false;
            });
    }

    function render() {
        var live = getLiveContext();
        ctxBadge.textContent = live.builder + (live.post_id > 0 ? ' #' + live.post_id : '');
        messagesBox.innerHTML = '';

        var modelsAvailable = hasConfiguredModels();
        if (!modelsAvailable && state.modelsLoaded) {
            var warn = el('div', { className: 'wppilot-ed-chat-notice' });
            warn.appendChild(el('p', { style: 'margin:0 0 8px;' }, state.error || strings.noProvider || 'No AI provider is configured.'));
            if (cfg.connectorsUrl) {
                warn.appendChild(el('a', {
                    href: cfg.connectorsUrl,
                    target: '_blank',
                    rel: 'noopener noreferrer',
                    className: 'wppilot-ed-chat-btn-ghost'
                }, strings.openConnectors || 'Open Connectors'));
            }
            messagesBox.appendChild(warn);
        }

        if (!state.consented) {
            var consentBox = el('div', { className: 'wppilot-ed-chat-notice' });
            consentBox.appendChild(el('p', { style: 'margin:0 0 8px;' }, strings.consentTitle || 'AI requests are sent to your selected provider.'));
            var consentBtn = el('button', { type: 'button', className: 'wppilot-ed-chat-btn-primary' }, strings.consentAction || 'Continue');
            consentBtn.addEventListener('click', function () {
                consentBtn.disabled = true;
                api('/chat/consent', 'POST', {}).then(function () {
                    state.consented = true;
                    render();
                }).catch(function (err) {
                    state.error = err.message;
                    render();
                });
            });
            consentBox.appendChild(consentBtn);
            messagesBox.appendChild(consentBox);
        }

        var session = state.session;
        if (session && Array.isArray(session.messages)) {
            session.messages.forEach(function (msg) {
                if (!msg || (!msg.content && (!msg.attachments || msg.attachments.length === 0))) {
                    return;
                }
                var cls = 'wppilot-ed-chat-msg ' + (msg.role === 'user' ? 'wppilot-ed-chat-msg--user' : 'wppilot-ed-chat-msg--assistant');
                messagesBox.appendChild(el('div', { className: cls }, msg.content || ''));
            });
        }

        if (session && Array.isArray(session.tool_calls)) {
            session.tool_calls.forEach(function (tc) {
                if (!tc) {
                    return;
                }
                var card = el('div', { className: 'wppilot-ed-chat-tool' });
                var head = el('div', { className: 'wppilot-ed-chat-tool__head' });
                head.appendChild(el('span', null, tc.ability || tc.function_name || 'tool'));
                head.appendChild(el('span', {
                    className: 'wppilot-ed-chat-tool__badge wppilot-ed-chat-tool__badge--' + (tc.status || 'idle')
                }, tc.status || 'idle'));
                card.appendChild(head);

                if (tc.reason) {
                    card.appendChild(el('div', { style: 'margin-top:4px;color:#475467;' }, tc.reason));
                }
                if (tc.error) {
                    card.appendChild(el('div', { style: 'margin-top:4px;color:#b42318;' }, tc.error));
                }

                if (tc.status === 'pending_approval') {
                    var acts = el('div', { className: 'wppilot-ed-chat-tool__actions' });
                    var approveBtn = el('button', { type: 'button', className: 'wppilot-ed-chat-btn-primary' }, strings.approve || 'Approve');
                    var denyBtn = el('button', { type: 'button', className: 'wppilot-ed-chat-btn-ghost' }, strings.deny || 'Deny');
                    approveBtn.addEventListener('click', function () {
                        handleApproval(tc.id, 'approve');
                    });
                    denyBtn.addEventListener('click', function () {
                        handleApproval(tc.id, 'deny');
                    });
                    acts.appendChild(approveBtn);
                    acts.appendChild(denyBtn);
                    card.appendChild(acts);
                }

                messagesBox.appendChild(card);
            });
        }

        if (state.error && modelsAvailable) {
            messagesBox.appendChild(el('div', { className: 'wppilot-ed-chat-msg wppilot-ed-chat-msg--error' }, state.error));
        }

        sendBtn.disabled = state.busy || !state.consented || !modelsAvailable;
        sendBtn.textContent = state.busy ? (strings.sending || 'Thinking…') : (strings.send || 'Send');
        messagesBox.scrollTop = messagesBox.scrollHeight;
    }

    function runAgentLoop(depth) {
        if (depth > 8) {
            state.busy = false;
            render();
            return Promise.resolve();
        }
        return api('/chat/model-step', 'POST', { session_id: state.sessionId }).then(function (step) {
            state.session = step.session;
            render();

            var calls = Array.isArray(step.tool_calls) ? step.tool_calls : [];
            var autoCall = calls.find(function (tc) {
                return tc && tc.status === 'approved';
            });

            if (autoCall) {
                return api('/chat/tools/execute', 'POST', {
                    session_id: state.sessionId,
                    tool_call_id: autoCall.id
                }).then(function (execRes) {
                    state.session = execRes.session;
                    render();
                    return runAgentLoop(depth + 1);
                });
            }

            state.busy = false;
            render();
            return Promise.resolve();
        });
    }

    function handleApproval(toolCallId, decision) {
        if (!state.sessionId || state.busy) {
            return;
        }
        state.busy = true;
        state.error = '';
        render();

        api('/chat/approvals', 'POST', {
            session_id: state.sessionId,
            tool_call_id: toolCallId,
            decision: decision
        }).then(function (res) {
            state.session = res.session;
            render();
            if (decision === 'deny') {
                return runAgentLoop(0);
            }
            return api('/chat/tools/execute', 'POST', {
                session_id: state.sessionId,
                tool_call_id: toolCallId
            }).then(function (execRes) {
                state.session = execRes.session;
                render();
                return runAgentLoop(0);
            });
        }).catch(function (err) {
            state.error = err.message;
            state.busy = false;
            render();
        });
    }

    function setOpen(nextOpen) {
        state.open = nextOpen;
        launcher.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
        if (nextOpen) {
            drawer.removeAttribute('hidden');
            if (!state.modelsLoaded) {
                loadModels(false);
            } else {
                render();
            }
            textarea.focus();
        } else {
            drawer.setAttribute('hidden', 'hidden');
            launcher.focus();
        }
    }

    launcher.addEventListener('click', function () {
        setOpen(!state.open);
    });
    closeBtn.addEventListener('click', function () {
        setOpen(false);
    });
    newBtn.addEventListener('click', function () {
        state.sessionId = null;
        state.session = null;
        state.error = '';
        render();
    });
    refreshBtn.addEventListener('click', function () {
        loadModels(true);
    });
    modelSelect.addEventListener('change', function () {
        var parts = modelSelect.value.split('::');
        state.selectedProvider = parts[0] || '';
        state.selectedModel = parts.slice(1).join('::');
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && state.open) {
            setOpen(false);
        }
    });

    composer.addEventListener('submit', function (event) {
        event.preventDefault();
        var text = (textarea.value || '').trim();
        if (!text || state.busy || !state.consented || !hasConfiguredModels()) {
            return;
        }

        state.busy = true;
        state.error = '';
        textarea.value = '';
        render();

        var editorCtx = getLiveContext();
        var req;
        if (!state.sessionId) {
            req = api('/chat/sessions', 'POST', {
                message: text,
                provider: state.selectedProvider,
                model: state.selectedModel,
                editor_context: editorCtx
            });
        } else {
            req = api('/chat/sessions/' + encodeURIComponent(state.sessionId), 'POST', {
                message: text,
                provider: state.selectedProvider,
                model: state.selectedModel,
                editor_context: editorCtx
            });
        }

        req.then(function (res) {
            state.session = res.session;
            state.sessionId = res.session ? res.session.id : state.sessionId;
            render();
            return runAgentLoop(0);
        }).catch(function (err) {
            state.error = err.message;
            state.busy = false;
            render();
        });
    });

    function mount() {
        if (!document.body || document.getElementById('wppilot-ed-chat-drawer')) {
            return;
        }
        document.body.appendChild(launcher);
        document.body.appendChild(drawer);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mount);
    } else {
        mount();
    }
})();

(() => {
    const widget = document.getElementById('consultationChatWidget');
    if (!widget) return;

    const endpoint = widget.dataset.endpoint;
    const launcher = document.getElementById('consultationChatLauncher');
    const panel = document.getElementById('consultationChatPanel');
    const closeButton = document.getElementById('consultationChatClose');
    const messagesElement = document.getElementById('consultationChatMessages');
    const emptyElement = document.getElementById('consultationChatEmpty');
    const presenceElement = document.getElementById('consultationChatPresence');
    const codeElement = document.getElementById('consultationChatCode');
    const startLink = document.getElementById('consultationChatStart');
    const form = document.getElementById('consultationChatForm');
    const input = document.getElementById('consultationChatInput');
    const sendButton = document.getElementById('consultationChatSend');
    const statusElement = document.getElementById('consultationChatStatus');
    const unreadElement = document.getElementById('consultationChatUnread');
    const shareButton = document.getElementById('consultationChatShare');
    const consultationForm = document.getElementById('consultationRequestForm');
    const consultationNotice = document.getElementById('consultationFormNotice');
    const codeStorageKey = 'fashionStudioConsultationCode';
    const openStorageKey = 'fashionStudioConsultationChatOpen';
    let code = '';
    let lastMessageId = 0;
    let pollTimer = null;
    let pollController = null;
    let sendInProgress = false;

    function setStatus(message, isError = false) {
        statusElement.textContent = message;
        statusElement.classList.toggle('is-error', isError);
    }

    function setOpen(isOpen, persist = true) {
        panel.hidden = !isOpen;
        launcher.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        if (persist) {
            localStorage.setItem(openStorageKey, isOpen ? '1' : '0');
        }
        if (isOpen) {
            if (code) input.focus({ preventScroll: true });
            else closeButton.focus({ preventScroll: true });
        } else {
            launcher.focus({ preventScroll: true });
        }
    }

    function setUnread(count) {
        const unread = Math.max(0, Number(count) || 0);
        unreadElement.hidden = unread === 0;
        unreadElement.textContent = unread > 99 ? '99+' : String(unread);
    }

    function setConversationCode(value, clearHistory = true) {
        const normalized = String(value || '').trim().toUpperCase();
        if (!/^TV-[A-Z0-9]{4,16}$/.test(normalized)) return false;
        if (normalized !== code) {
            if (pollController) pollController.abort();
            pollController = null;
            code = normalized;
            lastMessageId = 0;
            if (clearHistory) {
                messagesElement.replaceChildren();
            }
        }
        localStorage.setItem(codeStorageKey, code);
        codeElement.hidden = false;
        codeElement.textContent = 'Mã hội thoại: ' + code;
        form.hidden = false;
        startLink.hidden = true;
        shareButton.hidden = false;
        emptyElement.hidden = true;
        return true;
    }

    function makeProductCard(product) {
        const card = document.createElement('article');
        card.className = 'consult-chat-product';

        const image = document.createElement('img');
        image.src = product.image || '';
        image.alt = product.name || 'Sản phẩm được gợi ý';
        image.loading = 'lazy';
        image.addEventListener('error', () => {
            image.hidden = true;
        }, { once: true });

        const info = document.createElement('div');
        info.className = 'consult-chat-product-info';
        const name = document.createElement('p');
        name.className = 'consult-chat-product-name';
        name.textContent = product.name || 'Sản phẩm';
        const price = document.createElement('span');
        price.className = 'consult-chat-product-price';
        price.textContent = Number(product.price || 0).toLocaleString('vi-VN') + ' ₫';
        const size = document.createElement('span');
        size.className = 'consult-chat-product-size';
        size.textContent = 'Size shop gợi ý: ' + (product.suggested_size || 'Liên hệ shop');
        const addButton = document.createElement('button');
        addButton.type = 'button';
        addButton.textContent = Number(product.stock) > 0 ? 'Thêm vào giỏ hàng' : 'Tạm hết hàng';
        addButton.disabled = Number(product.stock) <= 0;
        addButton.addEventListener('click', () => addSuggestedProduct(product, addButton));
        info.append(name, price, size, addButton);
        card.append(image, info);
        return card;
    }

    function renderMessage(message) {
        const messageId = Number(message.id);
        if (!messageId || messageId <= lastMessageId
            || messagesElement.querySelector('[data-message-id="' + messageId + '"]')) {
            return false;
        }
        const article = document.createElement('article');
        article.className = 'consult-chat-message' + (message.sender_type === 'customer' ? ' is-customer' : '');
        article.dataset.messageId = String(messageId);

        const text = document.createElement('p');
        text.className = 'consult-chat-message-text';
        text.textContent = message.message_text || '';
        article.appendChild(text);

        (message.products || []).forEach(product => {
            article.appendChild(makeProductCard(product));
        });

        const time = document.createElement('time');
        time.className = 'consult-chat-message-time';
        time.dateTime = message.created_at || '';
        time.textContent = message.time || '';
        article.appendChild(time);
        messagesElement.appendChild(article);
        lastMessageId = messageId;
        return true;
    }

    function renderMessages(items, forceScroll = false) {
        if (!items.length) return;
        const wasNearBottom = messagesElement.scrollHeight - messagesElement.scrollTop - messagesElement.clientHeight < 80;
        emptyElement.hidden = true;
        items.slice().sort((a, b) => Number(a.id) - Number(b.id)).forEach(renderMessage);
        if (!panel.hidden && (forceScroll || wasNearBottom)) {
            messagesElement.scrollTop = messagesElement.scrollHeight;
        }
    }

    async function requestApi(body, method = 'GET', signal = undefined) {
        const query = new URLSearchParams(body);
        const url = method === 'GET' ? endpoint + '?' + query.toString() : endpoint;
        const options = {
            method,
            headers: { 'Accept': 'application/json' },
            signal
        };
        if (method === 'POST') options.body = query;
        const response = await fetch(url, options);
        let payload;
        try {
            payload = await response.json();
        } catch (error) {
            throw new Error('Phản hồi từ máy chủ không hợp lệ.');
        }
        if (!response.ok || !payload.success) {
            throw new Error(payload.message || 'Không thể kết nối với shop.');
        }
        return payload;
    }

    async function poll() {
        if (!code || sendInProgress || pollController) return;
        const requestedCode = code;
        const controller = new AbortController();
        pollController = controller;
        try {
            const result = await requestApi({
                action: 'fetch',
                client: 'customer',
                code: requestedCode,
                last_message_id: String(lastMessageId),
                is_open: panel.hidden ? '0' : '1'
            }, 'GET', controller.signal);
            if (requestedCode !== code || pollController !== controller) return;
            renderMessages(result.messages || [], lastMessageId === 0);
            presenceElement.textContent = result.shop_online ? 'Shop đang trực tuyến' : 'Shop sẽ phản hồi tại đây';
            presenceElement.classList.toggle('is-online', Boolean(result.shop_online));
            setUnread(panel.hidden ? result.unread_count : 0);
            if (result.ticket_status === 'closed') {
                input.disabled = true;
                sendButton.disabled = true;
                setStatus('Phiên tư vấn đã đóng. Hãy gửi yêu cầu mới nếu cần hỗ trợ thêm.');
            } else {
                input.disabled = false;
                sendButton.disabled = sendInProgress;
            }
        } catch (error) {
            if (error.name !== 'AbortError' && requestedCode === code) {
                setStatus(error.message, true);
            }
        } finally {
            if (pollController === controller) pollController = null;
        }
    }

    async function addSuggestedProduct(product, button) {
        const originalText = button.textContent;
        button.disabled = true;
        button.textContent = 'Đang thêm...';
        try {
            const colors = String(product.colors || '').split(',').map(value => value.trim()).filter(Boolean);
            const body = new URLSearchParams({
                product_id: String(product.id),
                size: product.suggested_size || 'M',
                color: colors[0] || 'Mặc định',
                quantity: '1'
            });
            const response = await fetch('api/cart.php?action=add', {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body
            });
            const result = await response.json();
            if (!response.ok || result.status !== 'success') {
                throw new Error(result.message || 'Không thể thêm sản phẩm vào giỏ.');
            }
            if (typeof window.updateCartBadge === 'function') {
                window.updateCartBadge(result.total_count);
            }
            button.textContent = 'Đã thêm vào giỏ';
            setStatus('Đã thêm ' + (result.product_name || 'sản phẩm') + ' vào giỏ hàng.');
        } catch (error) {
            button.disabled = false;
            button.textContent = originalText;
            setStatus(error.message, true);
        }
    }

    launcher.addEventListener('click', () => {
        const shouldOpen = panel.hidden;
        setOpen(shouldOpen);
        if (shouldOpen) poll();
    });
    closeButton.addEventListener('click', () => setOpen(false));

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!code || sendInProgress) return;
        const message = input.value.trim();
        if (!message) return;
        const requestedCode = code;
        sendInProgress = true;
        sendButton.disabled = true;
        input.disabled = true;
        input.value = '';
        if (pollController) pollController.abort();
        pollController = null;
        setStatus('');
        let shouldPoll = false;
        try {
            const result = await requestApi({
                action: 'send',
                client: 'customer',
                code: requestedCode,
                message
            }, 'POST');
            if (requestedCode !== code) return;
            renderMessages(result.message ? [result.message] : result.messages || []);
            shouldPoll = true;
        } catch (error) {
            if (requestedCode === code) {
                input.value = input.value.trim() ? input.value : message;
                setStatus(error.message, true);
                shouldPoll = true;
            }
        } finally {
            sendInProgress = false;
            input.disabled = false;
            sendButton.disabled = false;
            if (!input.disabled) input.focus({ preventScroll: true });
            if (shouldPoll) poll();
        }
    });

    shareButton.addEventListener('click', async () => {
        if (!code) return;
        const shareUrl = new URL(window.location.href);
        shareUrl.searchParams.set('tu-van', code);
        try {
            await navigator.clipboard.writeText(shareUrl.toString());
            setStatus('Đã sao chép đường dẫn hội thoại.');
        } catch (error) {
            setStatus('Mã hội thoại của bạn là ' + code + '.');
        }
    });

    if (consultationForm) {
        consultationForm.addEventListener('submit', async event => {
            event.preventDefault();
            if (consultationForm.dataset.submitting === '1') return;
            consultationForm.dataset.submitting = '1';
            const submitButton = consultationForm.querySelector('[type="submit"]');
            submitButton.disabled = true;
            consultationNotice.hidden = true;
            consultationNotice.classList.remove('is-error');
            try {
                const formData = new FormData(consultationForm);
                formData.set('action', 'submit');
                const response = await fetch(consultationForm.action, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: new URLSearchParams(formData)
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Không thể gửi yêu cầu tư vấn.');
                }
                setConversationCode(result.code);
                schedulePolling();
                localStorage.setItem(openStorageKey, '1');
                setOpen(true);
                await poll();
                consultationNotice.textContent = 'Đã gửi yêu cầu. Mã hội thoại của bạn: ' + result.code;
                consultationNotice.hidden = false;
                consultationForm.reset();
            } catch (error) {
                consultationNotice.textContent = error.message;
                consultationNotice.hidden = false;
                consultationNotice.classList.add('is-error');
            } finally {
                delete consultationForm.dataset.submitting;
                submitButton.disabled = false;
            }
        });
    }

    const sharedCode = new URLSearchParams(window.location.search).get('tu-van');
    if (sharedCode && setConversationCode(sharedCode)) {
        const cleanUrl = new URL(window.location.href);
        cleanUrl.searchParams.delete('tu-van');
        window.history.replaceState({}, '', cleanUrl);
        localStorage.setItem(openStorageKey, '1');
        setOpen(true);
    } else {
        setConversationCode(localStorage.getItem(codeStorageKey), false);
        if (localStorage.getItem(openStorageKey) === '1') {
            setOpen(true, false);
        }
    }

    if (code) poll();
    function schedulePolling() {
        if (pollTimer) window.clearInterval(pollTimer);
        pollTimer = null;
        if (!code) return;
        pollTimer = window.setInterval(poll, document.hidden ? 10000 : 1800);
    }
    document.addEventListener('visibilitychange', () => {
        schedulePolling();
        if (!document.hidden) poll();
    });
    schedulePolling();
    window.addEventListener('beforeunload', () => {
        if (pollTimer) window.clearInterval(pollTimer);
    }, { once: true });
})();

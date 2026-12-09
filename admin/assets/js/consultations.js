(() => {
    const desk = document.getElementById('consultationDesk');
    if (!desk) return;

    const endpoint = 'ajax/consultation_chat.php';
    const syncEndpoint = desk.dataset.syncEndpoint || '../api/chat_sync.php';
    const csrfToken = desk.dataset.csrfToken;
    const ticketList = document.getElementById('consultationTickets');
    const ticketCount = document.getElementById('ticketCount');
    const ticketSearch = document.getElementById('ticketSearch');
    const statusFilter = document.getElementById('ticketStatusFilter');
    const chatEmpty = document.getElementById('consultationChatEmpty');
    const chatView = document.getElementById('consultationChatView');
    const messageList = document.getElementById('consultationMessages');
    const replyForm = document.getElementById('consultationReplyForm');
    const replyInput = document.getElementById('consultationReplyInput');
    const sendButton = document.getElementById('sendConsultationReply');
    const statusSelect = document.getElementById('activeTicketStatus');
    const actionStatus = document.getElementById('consultationActionStatus');
    const profile = document.getElementById('consultationProfile');
    const noteInput = document.getElementById('consultationAdminNote');
    const saveNoteButton = document.getElementById('saveConsultationNote');
    const productSearch = document.getElementById('productSearch');
    const productResults = document.getElementById('consultationProductResults');
    const selectedProductsElement = document.getElementById('selectedConsultationProducts');
    const toast = document.getElementById('consultationToast');
    const zaloLink = document.getElementById('openCustomerZalo');
    let tickets = [];
    let selectedTicket = null;
    let selectedProducts = [];
    let lastMessageId = 0;
    let renderedMessageIds = new Set();
    let listBusy = false;
    let messageController = null;
    let syncSequence = 0;
    let sending = false;
    let noteSaving = false;
    let searchTimer = 0;
    let productTimer = 0;
    let toastTimer = 0;

    const statusLabels = {
        pending: 'Chờ trả lời',
        active: 'Đang chat',
        closed: 'Đã đóng'
    };

    function showToast(message) {
        toast.textContent = message;
        toast.classList.add('is-visible');
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => toast.classList.remove('is-visible'), 2800);
    }

    function showActionStatus(message, isError = false) {
        actionStatus.textContent = message;
        actionStatus.classList.toggle('is-error', isError);
    }

    async function requestApi(values) {
        const body = new URLSearchParams({ csrf_token: csrfToken, ...values });
        const response = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            body
        });
        let result;
        try {
            result = await response.json();
        } catch (error) {
            throw new Error('Phản hồi từ máy chủ không hợp lệ.');
        }
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Không thể hoàn tất thao tác.');
        }
        return result;
    }

    async function requestSync(values, method = 'GET', signal = undefined) {
        const body = new URLSearchParams(values);
        const url = method === 'GET' ? syncEndpoint + '?' + body.toString() : syncEndpoint;
        const options = {
            method,
            headers: { 'Accept': 'application/json' },
            signal
        };
        if (method === 'POST') options.body = body;
        const response = await fetch(url, options);
        let result;
        try {
            result = await response.json();
        } catch (error) {
            throw new Error('Phản hồi từ máy chủ không hợp lệ.');
        }
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Không thể đồng bộ tin nhắn.');
        }
        return result;
    }

    function cancelMessageRequest() {
        syncSequence += 1;
        if (messageController) messageController.abort();
        messageController = null;
    }

    function formatTime(value) {
        if (!value) return '';
        const date = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return '';
        return date.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
    }

    function productImageUrl(image) {
        const value = String(image || '').trim();
        if (!value) return '';
        if (/^https?:\/\//i.test(value) || value.startsWith('/')) return value;
        return '../' + value.replace(/^\.?\//, '');
    }

    function makeTicket(ticket) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'consultation-ticket' + (selectedTicket && Number(ticket.id) === Number(selectedTicket.id) ? ' is-selected' : '');
        button.dataset.ticketId = String(ticket.id);

        const top = document.createElement('span');
        top.className = 'consultation-ticket-top';
        const name = document.createElement('span');
        name.className = 'consultation-ticket-name';
        name.textContent = ticket.customer_name || 'Khách hàng';
        const code = document.createElement('span');
        code.className = 'consultation-ticket-code';
        code.textContent = ticket.code || '';
        top.append(name, code);

        const preview = document.createElement('span');
        preview.className = 'consultation-ticket-preview';
        preview.textContent = ticket.last_message || 'Chưa có nội dung trao đổi';

        const meta = document.createElement('span');
        meta.className = 'consultation-ticket-meta';
        const status = document.createElement('span');
        status.className = 'consultation-ticket-status is-' + (ticket.status || 'closed') + (ticket.customer_online ? ' is-online' : '');
        status.textContent = (statusLabels[ticket.status] || 'Khác') + (ticket.customer_online ? ' · Khách trực tuyến' : '');
        const right = document.createElement('span');
        right.className = 'consultation-ticket-time';
        right.textContent = formatTime(ticket.updated_at || ticket.created_at);
        if (Number(ticket.unread_count) > 0) {
            const badge = document.createElement('span');
            badge.className = 'consultation-unread-badge';
            badge.textContent = Number(ticket.unread_count) > 99 ? '99+' : String(ticket.unread_count);
            right.appendChild(badge);
        }
        meta.append(status, right);
        button.append(top, preview, meta);
        return button;
    }

    function renderTicketList() {
        ticketList.replaceChildren();
        ticketCount.textContent = tickets.length + (tickets.length === 1 ? ' phiếu' : ' phiếu');
        if (!tickets.length) {
            const empty = document.createElement('p');
            empty.className = 'consultation-empty';
            empty.textContent = 'Không tìm thấy phiếu tư vấn phù hợp.';
            ticketList.appendChild(empty);
            return;
        }
        tickets.forEach(ticket => ticketList.appendChild(makeTicket(ticket)));
    }

    function setProfileValue(label, value, href) {
        const wrapper = document.createElement('div');
        const term = document.createElement('dt');
        term.textContent = label;
        const description = document.createElement('dd');
        if (href && value) {
            const link = document.createElement('a');
            link.href = href;
            link.textContent = value;
            description.appendChild(link);
        } else {
            description.textContent = value || 'Chưa cung cấp';
        }
        wrapper.append(term, description);
        return wrapper;
    }

    function normalizePhone(phone) {
        let digits = String(phone || '').replace(/\D/g, '');
        if (digits.startsWith('0') && digits.length >= 10) digits = '84' + digits.slice(1);
        else if (digits.length === 9 || digits.length === 10) digits = '84' + digits;
        return /^\d{10,12}$/.test(digits) ? digits : '';
    }

    function renderProfile(ticket) {
        const phone = ticket.guest_contact || '';
        profile.replaceChildren(
            setProfileValue('Chiều cao', ticket.height ? ticket.height + (String(ticket.height).match(/cm/i) ? '' : ' cm') : ''),
            setProfileValue('Cân nặng', ticket.weight ? ticket.weight + (String(ticket.weight).match(/kg/i) ? '' : ' kg') : ''),
            setProfileValue('Phong cách', ticket.style_tag),
            setProfileValue('Ngân sách', ticket.budget_range),
            setProfileValue('SĐT / Zalo', phone, phone ? 'tel:' + phone : '')
        );
        const digits = normalizePhone(phone);
        zaloLink.hidden = !digits;
        zaloLink.href = digits ? 'https://zalo.me/' + digits : '#';
        noteInput.value = ticket.admin_note || '';
        noteInput.disabled = false;
        saveNoteButton.disabled = false;
    }

    function setComposerState() {
        const hasContent = Boolean(replyInput.value.trim() || selectedProducts.length);
        const isClosed = !selectedTicket || selectedTicket.status === 'closed';
        replyInput.disabled = !selectedTicket || isClosed || sending;
        sendButton.disabled = !selectedTicket || isClosed || !hasContent || sending;
        if (isClosed && selectedTicket) {
            showActionStatus('Phiếu đã đóng. Đổi trạng thái để tiếp tục trả lời.');
        } else if (isClosed) {
            showActionStatus('');
        }
    }

    function renderSelectedProducts() {
        selectedProductsElement.replaceChildren();
        selectedProducts.forEach((product, index) => {
            const chip = document.createElement('span');
            chip.className = 'consultation-product-chip';
            const label = document.createElement('span');
            label.textContent = product.name + (product.suggested_size ? ' · ' + product.suggested_size : '');
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.setAttribute('aria-label', 'Bỏ ' + product.name);
            remove.innerHTML = '<i data-lucide="x"></i>';
            remove.addEventListener('click', () => {
                selectedProducts.splice(index, 1);
                renderSelectedProducts();
                setComposerState();
            });
            chip.append(label, remove);
            selectedProductsElement.appendChild(chip);
        });
        if (window.lucide) window.lucide.createIcons({ attrs: { 'stroke-width': 1.5 }, nameAttr: 'data-lucide' });
    }

    function addMessageProduct(parent, product) {
        const card = document.createElement('div');
        card.className = 'consultation-message-product';
        if (product.image) {
            const image = document.createElement('img');
            image.src = productImageUrl(product.image);
            image.alt = product.name || 'Sản phẩm gợi ý';
            image.loading = 'lazy';
            image.addEventListener('error', () => image.remove(), { once: true });
            card.appendChild(image);
        }
        const info = document.createElement('div');
        const name = document.createElement('strong');
        name.textContent = product.name || 'Sản phẩm';
        const price = document.createElement('span');
        price.textContent = Number(product.price || 0).toLocaleString('vi-VN') + ' ₫';
        const size = document.createElement('span');
        size.textContent = 'Size gợi ý: ' + (product.suggested_size || 'Liên hệ shop');
        info.append(name, price, size);
        card.appendChild(info);
        parent.appendChild(card);
    }

    function appendMessage(message) {
        const messageId = Number(message.id);
        if (!messageId || messageId <= lastMessageId || renderedMessageIds.has(messageId)
            || messageList.querySelector('[data-message-id="' + messageId + '"]')) {
            return false;
        }
        renderedMessageIds.add(messageId);
        const isCustomer = message.sender_type === 'customer';
        const article = document.createElement('article');
        article.className = 'consultation-message' + (isCustomer ? '' : ' is-shop') + (message.is_auto ? ' is-auto' : '');
        article.dataset.messageId = String(messageId);

        if (message.message_text) {
            const text = document.createElement('p');
            text.className = 'consultation-message-text';
            text.textContent = message.message_text;
            article.appendChild(text);
        }
        (message.products || []).forEach(product => addMessageProduct(article, product));

        const meta = document.createElement('div');
        meta.className = 'consultation-message-meta';
        const sender = document.createElement('span');
        sender.textContent = isCustomer ? 'Khách hàng' : (message.is_auto ? 'Tin nhắn tự động' : 'Shop');
        const time = document.createElement('time');
        time.className = 'consultation-message-time';
        time.dateTime = message.created_at || '';
        time.textContent = message.time || '';
        meta.append(sender, time);
        article.appendChild(meta);
        messageList.appendChild(article);
        lastMessageId = messageId;
        return true;
    }

    function appendMessages(items, forceScroll = false) {
        if (!items.length) return;
        const wasNearBottom = messageList.scrollHeight - messageList.scrollTop - messageList.clientHeight < 80;
        items.slice().sort((a, b) => Number(a.id) - Number(b.id)).forEach(appendMessage);
        if (forceScroll || wasNearBottom) {
            messageList.scrollTop = messageList.scrollHeight;
        }
    }

    async function selectTicket(ticket) {
        if (!ticket) return;
        cancelMessageRequest();
        sending = false;
        selectedTicket = ticket;
        lastMessageId = 0;
        renderedMessageIds = new Set();
        selectedProducts = [];
        renderSelectedProducts();
        renderTicketList();
        document.getElementById('activeCustomerName').textContent = ticket.customer_name || 'Khách hàng';
        document.getElementById('activeTicketCode').textContent = ticket.code || '';
        statusSelect.value = ticket.status;
        chatEmpty.hidden = true;
        chatView.hidden = false;
        messageList.replaceChildren();
        renderProfile(ticket);
        setComposerState();
        showActionStatus('');
        await pollMessages();
    }

    function clearSelectedTicket() {
        cancelMessageRequest();
        sending = false;
        selectedTicket = null;
        selectedProducts = [];
        lastMessageId = 0;
        renderedMessageIds = new Set();
        chatView.hidden = true;
        chatEmpty.hidden = false;
        messageList.replaceChildren();
        profile.replaceChildren();
        replyInput.value = '';
        noteInput.value = '';
        noteInput.disabled = true;
        saveNoteButton.disabled = true;
        statusSelect.value = 'pending';
        showActionStatus('');
        renderSelectedProducts();
        setComposerState();
    }

    async function refreshTickets() {
        if (listBusy) return;
        listBusy = true;
        try {
            const result = await requestApi({
                action: 'list_tickets',
                status: statusFilter.value,
                q: ticketSearch.value.trim()
            });
            tickets = result.tickets || [];
            renderTicketList();
            if (selectedTicket) {
                const updated = tickets.find(ticket => Number(ticket.id) === Number(selectedTicket.id));
                if (updated) {
                    selectedTicket = updated;
                    if (document.activeElement !== noteInput) noteInput.value = updated.admin_note || '';
                    statusSelect.value = updated.status;
                } else {
                    clearSelectedTicket();
                }
            }
            if (!selectedTicket && tickets.length) {
                const initialId = Number(desk.dataset.initialTicket || 0);
                const first = tickets.find(ticket => Number(ticket.id) === initialId) || tickets[0];
                await selectTicket(first);
            }
            if (selectedTicket && tickets.some(ticket => Number(ticket.id) === Number(selectedTicket.id))) {
                const activeButton = ticketList.querySelector('[data-ticket-id="' + selectedTicket.id + '"]');
                if (activeButton) activeButton.classList.add('is-selected');
            }
        } catch (error) {
            ticketCount.textContent = 'Không thể tải';
            if (!tickets.length) {
                ticketList.replaceChildren();
                const empty = document.createElement('p');
                empty.className = 'consultation-empty';
                empty.textContent = error.message;
                ticketList.appendChild(empty);
            }
        } finally {
            listBusy = false;
        }
    }

    async function pollMessages() {
        if (!selectedTicket || sending || messageController) return;
        const requestedTicketId = Number(selectedTicket.id);
        const requestedCode = selectedTicket.code;
        const controller = new AbortController();
        const requestId = ++syncSequence;
        messageController = controller;
        try {
            const result = await requestSync({
                action: 'fetch',
                client: 'admin',
                code: requestedCode,
                last_message_id: String(lastMessageId)
            }, 'GET', controller.signal);
            if (syncSequence !== requestId || !selectedTicket
                || Number(selectedTicket.id) !== requestedTicketId) return;
            appendMessages(result.messages || [], lastMessageId === 0);
            selectedTicket.status = result.ticket_status;
            statusSelect.value = result.ticket_status;
            setComposerState();
        } catch (error) {
            if (error.name !== 'AbortError' && syncSequence === requestId) {
                showActionStatus(error.message, true);
            }
        } finally {
            if (messageController === controller) messageController = null;
        }
    }

    async function searchProducts() {
        const query = productSearch.value.trim();
        productResults.replaceChildren();
        if (!query) return;
        const loading = document.createElement('p');
        loading.className = 'consultation-empty';
        loading.textContent = 'Đang tìm sản phẩm...';
        productResults.appendChild(loading);
        try {
            const result = await requestApi({ action: 'search_products', q: query });
            if (query !== productSearch.value.trim()) return;
            productResults.replaceChildren();
            if (!result.products.length) {
                const empty = document.createElement('p');
                empty.className = 'consultation-empty';
                empty.textContent = 'Không tìm thấy sản phẩm.';
                productResults.appendChild(empty);
                return;
            }
            result.products.forEach(product => {
                const card = document.createElement('article');
                card.className = 'consultation-product-result';
                if (product.image) {
                    const image = document.createElement('img');
                    image.src = productImageUrl(product.image);
                    image.alt = '';
                    image.loading = 'lazy';
                    image.addEventListener('error', () => image.remove(), { once: true });
                    card.appendChild(image);
                }
                const main = document.createElement('div');
                main.className = 'consultation-product-result-main';
                const name = document.createElement('span');
                name.className = 'consultation-product-result-name';
                name.textContent = product.name || 'Sản phẩm';
                const meta = document.createElement('span');
                meta.className = 'consultation-product-result-meta';
                const price = document.createElement('span');
                price.textContent = Number(product.price || 0).toLocaleString('vi-VN') + ' ₫';
                const stock = document.createElement('span');
                stock.textContent = 'Kho ' + Number(product.stock || 0);
                meta.append(price, stock);
                const controls = document.createElement('div');
                controls.className = 'consultation-product-result-actions';
                const sizeSelect = document.createElement('select');
                sizeSelect.className = 'consultation-control';
                sizeSelect.setAttribute('aria-label', 'Size gợi ý cho ' + (product.name || 'sản phẩm'));
                const sizes = String(product.sizes || '').split(',').map(value => value.trim()).filter(Boolean);
                const noSize = document.createElement('option');
                noSize.value = '';
                noSize.textContent = sizes.length ? 'Chọn size' : 'Không chọn size';
                sizeSelect.appendChild(noSize);
                sizes.forEach(size => {
                    const option = document.createElement('option');
                    option.value = size;
                    option.textContent = size;
                    sizeSelect.appendChild(option);
                });
                const insert = document.createElement('button');
                insert.type = 'button';
                insert.className = 'consultation-secondary-button';
                insert.textContent = 'Chèn';
                insert.disabled = !selectedTicket || Number(product.stock) <= 0 || sizes.length > 0;
                sizeSelect.addEventListener('change', () => {
                    insert.disabled = !selectedTicket || Number(product.stock) <= 0 || (sizes.length > 0 && !sizeSelect.value);
                });
                insert.addEventListener('click', () => {
                    if (selectedProducts.length >= 5) {
                        showActionStatus('Mỗi tin nhắn có thể đính kèm tối đa 5 sản phẩm.', true);
                        return;
                    }
                    if (selectedProducts.some(item => Number(item.product_id) === Number(product.id))) {
                        showActionStatus('Sản phẩm này đã được chèn.', true);
                        return;
                    }
                    selectedProducts.push({
                        product_id: Number(product.id),
                        name: product.name,
                        image: product.image,
                        price: Number(product.price),
                        suggested_size: sizeSelect.value
                    });
                    renderSelectedProducts();
                    setComposerState();
                    showActionStatus('Đã thêm sản phẩm vào nội dung trả lời.');
                });
                controls.append(sizeSelect, insert);
                main.append(name, meta, controls);
                card.appendChild(main);
                productResults.appendChild(card);
            });
        } catch (error) {
            productResults.replaceChildren();
            const failure = document.createElement('p');
            failure.className = 'consultation-empty';
            failure.textContent = error.message;
            productResults.appendChild(failure);
        }
    }

    ticketList.addEventListener('click', event => {
        const button = event.target.closest('[data-ticket-id]');
        if (!button) return;
        const ticket = tickets.find(item => Number(item.id) === Number(button.dataset.ticketId));
        if (ticket) selectTicket(ticket);
    });

    document.getElementById('refreshTickets').addEventListener('click', refreshTickets);
    statusFilter.addEventListener('change', refreshTickets);
    ticketSearch.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(refreshTickets, 250);
    });
    productSearch.addEventListener('input', () => {
        window.clearTimeout(productTimer);
        productTimer = window.setTimeout(searchProducts, 250);
    });
    replyInput.addEventListener('input', setComposerState);

    replyForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!selectedTicket || sending) return;
        const message = replyInput.value.trim();
        if (!message && !selectedProducts.length) {
            showActionStatus('Nhập nội dung hoặc chèn ít nhất một sản phẩm.', true);
            return;
        }
        cancelMessageRequest();
        const requestedTicketId = Number(selectedTicket.id);
        const requestedCode = selectedTicket.code;
        const requestId = ++syncSequence;
        const controller = new AbortController();
        const messageToSend = message;
        const productsToSend = selectedProducts.map(({ product_id, suggested_size }) => ({ product_id, suggested_size }));
        sending = true;
        replyInput.value = '';
        setComposerState();
        showActionStatus('Đang gửi...');
        try {
            messageController = controller;
            const result = await requestSync({
                action: 'send',
                client: 'admin',
                csrf_token: csrfToken,
                code: requestedCode,
                message: messageToSend,
                products: JSON.stringify(productsToSend)
            }, 'POST', controller.signal);
            if (syncSequence !== requestId || !selectedTicket
                || Number(selectedTicket.id) !== requestedTicketId) return;
            appendMessages(result.message ? [result.message] : result.messages || []);
            selectedProducts = [];
            renderSelectedProducts();
            selectedTicket.status = result.ticket_status;
            statusSelect.value = result.ticket_status;
            setComposerState();
            showActionStatus('Đã gửi phản hồi.');
            await refreshTickets();
        } catch (error) {
            if (syncSequence === requestId && error.name !== 'AbortError') {
                if (selectedTicket && Number(selectedTicket.id) === requestedTicketId && !replyInput.value) {
                    replyInput.value = messageToSend;
                }
                showActionStatus(error.message, true);
            }
        } finally {
            if (syncSequence === requestId) {
                messageController = null;
                sending = false;
                setComposerState();
                pollMessages();
            }
        }
    });

    statusSelect.addEventListener('change', async () => {
        if (!selectedTicket) return;
        const previous = selectedTicket.status;
        const next = statusSelect.value;
        statusSelect.disabled = true;
        try {
            const result = await requestApi({
                action: 'set_status',
                consultation_id: String(selectedTicket.id),
                status: next
            });
            selectedTicket.status = result.status;
            showActionStatus('Đã cập nhật trạng thái.');
            setComposerState();
            await refreshTickets();
        } catch (error) {
            statusSelect.value = previous;
            showActionStatus(error.message, true);
        } finally {
            statusSelect.disabled = false;
        }
    });

    document.getElementById('copyConsultationLink').addEventListener('click', async () => {
        if (!selectedTicket || !selectedTicket.code) return;
        const shareUrl = new URL('../index.php', window.location.href);
        shareUrl.searchParams.set('tu-van', selectedTicket.code);
        try {
            await navigator.clipboard.writeText(shareUrl.toString());
            showToast('Đã sao chép link phiếu ' + selectedTicket.code + '.');
        } catch (error) {
            showToast('Không thể sao chép link. Hãy kiểm tra quyền clipboard của trình duyệt.');
        }
    });

    saveNoteButton.addEventListener('click', async () => {
        if (!selectedTicket || noteSaving) return;
        noteSaving = true;
        saveNoteButton.disabled = true;
        try {
            await requestApi({
                action: 'update_note',
                consultation_id: String(selectedTicket.id),
                admin_note: noteInput.value
            });
            selectedTicket.admin_note = noteInput.value;
            showToast('Đã lưu ghi chú nội bộ.');
            await refreshTickets();
        } catch (error) {
            showToast(error.message);
        } finally {
            noteSaving = false;
            saveNoteButton.disabled = !selectedTicket;
        }
    });

    let ticketPollTimer = 0;
    let messagePollTimer = 0;
    function schedulePolling() {
        window.clearInterval(ticketPollTimer);
        window.clearInterval(messagePollTimer);
        ticketPollTimer = window.setInterval(refreshTickets, document.hidden ? 15000 : 5000);
        messagePollTimer = window.setInterval(pollMessages, document.hidden ? 10000 : 1800);
    }
    document.addEventListener('visibilitychange', () => {
        schedulePolling();
        if (!document.hidden) {
            refreshTickets();
            pollMessages();
        }
    });
    schedulePolling();
    refreshTickets();
})();

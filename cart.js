// --- XỬ LÝ MODAL POPUP VÀ API GIỎ HÀNG AJAX ---
let currentProductMaxStock = 999;

function openModal(product, actionType) {
    if (!product) return;

    currentProductMaxStock = parseInt(product.stock) || 1;

    document.getElementById('modalProductId').value = product.id;
    document.getElementById('modalName').innerText = product.name || '';
    document.getElementById('modalPrice').innerText = Number(product.price).toLocaleString('vi-VN') + ' VNĐ';
    document.getElementById('modalImg').src = product.image || '';
    document.getElementById('modalStockText').innerText = 'Kho còn: ' + currentProductMaxStock + ' sản phẩm';
    document.getElementById('modalQtyInput').value = 1;

    // Hiển thị mô tả nếu có
    const descEl = document.getElementById('modalDescription');
    if (descEl) {
        if (product.description && product.description.trim() !== '') {
            descEl.innerText = product.description;
            descEl.style.display = 'block';
        } else {
            descEl.style.display = 'none';
        }
    }

    // Xử lý Phân Loại Size
    const sizesArr = (product.sizes && product.sizes.trim() !== '') ? product.sizes.split(',') : ['M'];
    const sizeContainer = document.getElementById('modalSizePills');
    sizeContainer.innerHTML = '';
    sizesArr.forEach((sz, idx) => {
        const cleanSz = sz.trim();
        if (!cleanSz) return;
        const pill = document.createElement('div');
        pill.className = 'pill-option' + (idx === 0 ? ' selected' : '');
        pill.innerText = cleanSz;
        pill.onclick = () => {
            document.querySelectorAll('#modalSizePills .pill-option').forEach(p => p.classList.remove('selected'));
            pill.classList.add('selected');
            document.getElementById('modalSelectedSize').value = cleanSz;
        };
        sizeContainer.appendChild(pill);
    });
    document.getElementById('modalSelectedSize').value = sizesArr[0].trim();

    // Xử lý Phân Loại Màu
    const colorsArr = (product.colors && product.colors.trim() !== '') ? product.colors.split(',') : ['Mặc định'];
    const colorContainer = document.getElementById('modalColorPills');
    colorContainer.innerHTML = '';
    colorsArr.forEach((cl, idx) => {
        const cleanCl = cl.trim();
        if (!cleanCl) return;
        const pill = document.createElement('div');
        pill.className = 'pill-option' + (idx === 0 ? ' selected' : '');
        pill.innerText = cleanCl;
        pill.onclick = () => {
            document.querySelectorAll('#modalColorPills .pill-option').forEach(p => p.classList.remove('selected'));
            pill.classList.add('selected');
            document.getElementById('modalSelectedColor').value = cleanCl;
        };
        colorContainer.appendChild(pill);
    });
    document.getElementById('modalSelectedColor').value = colorsArr[0].trim();

    // Xử lý nút bấm footer modal
    const footer = document.getElementById('modalFooterBtns');
    footer.innerHTML = '';
    if (actionType === 'cart') {
        footer.innerHTML = '<button type="button" onclick="submitAddToCartAjax()" class="btn-confirm-cart">🛒 Thêm Vào Giỏ Hàng (Ajax)</button>';
    } else {
        footer.innerHTML = '<button type="submit" name="buy_now_modal" class="btn-confirm-buy">⚡ Mua Ngay Bây Giờ</button>';
    }

    document.getElementById('productModalOverlay').classList.add('active');
}

// Thêm vào giỏ hàng bằng API Cart mà không cần tải lại trang
function submitAddToCartAjax() {
    const pId = document.getElementById('modalProductId').value;
    const size = document.getElementById('modalSelectedSize').value;
    const color = document.getElementById('modalSelectedColor').value;
    const qty = document.getElementById('modalQtyInput').value;
    const modalImage = document.getElementById('modalImg');
    const sourceRect = modalImage ? modalImage.getBoundingClientRect() : null;
    const sourceImage = modalImage ? modalImage.src : '';

    const formData = new FormData();
    formData.append('product_id', pId);
    formData.append('size', size);
    formData.append('color', color);
    formData.append('quantity', qty);

    fetch('api/cart.php?action=add', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        closeModalDirect();
        if (data.status === 'success') {
            showToast('🎉 ' + data.message, 'success');
            animateProductToCart(sourceRect, sourceImage, () => {
                // Cập nhật số lượng giỏ hàng khi sản phẩm chạm giỏ
                updateCartBadge(data.total_count);
            });
        } else {
            showToast('⚠️ ' + data.message, 'error');
        }
    })
    .catch(err => {
        console.error(err);
        showToast('Có lỗi khi thêm vào giỏ hàng.', 'error');
    });
}

function updateCartBadge(count) {
    let badge = document.querySelector('.cart-badge');
    const wrapper = document.querySelector('.cart-btn-wrapper');
    if (count > 0) {
        if (!badge && wrapper) {
            badge = document.createElement('span');
            badge.className = 'cart-badge';
            wrapper.appendChild(badge);
        }
        if (badge) {
            badge.innerText = count;
            badge.classList.remove('cart-badge-pop');
            void badge.offsetWidth;
            badge.classList.add('cart-badge-pop');
        }
    } else if (badge) {
        badge.remove();
    }

    if (wrapper) {
        wrapper.classList.remove('cart-bump');
        void wrapper.offsetWidth;
        wrapper.classList.add('cart-bump');
        setTimeout(() => wrapper.classList.remove('cart-bump'), 500);
    }
}

function animateProductToCart(sourceRect, sourceImage, onArrive) {
    if (!sourceRect || !sourceImage) {
        if (onArrive) onArrive();
        return;
    }

    const target = document.querySelector('.cart-btn-wrapper') || document.querySelector('.btn-cart-notify');
    if (!target) {
        if (onArrive) onArrive();
        return;
    }

    const targetRect = target.getBoundingClientRect();
    const flyer = document.createElement('div');
    flyer.className = 'fly-to-cart';
    const flyerImage = document.createElement('img');
    flyerImage.src = sourceImage;
    flyerImage.alt = '';
    flyer.appendChild(flyerImage);
    flyer.style.left = (sourceRect.left + sourceRect.width / 2) + 'px';
    flyer.style.top = (sourceRect.top + sourceRect.height / 2) + 'px';
    document.body.appendChild(flyer);

    const startX = sourceRect.left + sourceRect.width / 2;
    const startY = sourceRect.top + sourceRect.height / 2;
    const endX = targetRect.left + targetRect.width / 2;
    const endY = targetRect.top + targetRect.height / 2;
    const dx = endX - startX;
    const dy = endY - startY;

    const arrive = () => {
        if (onArrive) onArrive();
        flyer.remove();
    };

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !flyer.animate) {
        arrive();
        return;
    }

    const midX = dx * 0.5;
    const midY = dy * 0.5;
    const loopDirection = dx >= 0 ? 1 : -1;

    const animation = flyer.animate([
        { transform: 'translate(-50%, -50%) scale(1) rotate(0deg)', opacity: 1, offset: 0 },
        { transform: `translate(calc(-50% + ${dx * 0.12}px), calc(-50% + ${dy * 0.12}px - ${95 * loopDirection}px)) scale(0.92) rotate(${-35 * loopDirection}deg)`, opacity: 1, offset: 0.18 },
        { transform: `translate(calc(-50% + ${midX - 110 * loopDirection}px), calc(-50% + ${midY - 170}px)) scale(0.78) rotate(${140 * loopDirection}deg)`, opacity: 1, offset: 0.48 },
        { transform: `translate(calc(-50% + ${midX + 95 * loopDirection}px), calc(-50% + ${midY - 70}px)) scale(0.58) rotate(${260 * loopDirection}deg)`, opacity: 1, offset: 0.72 },
        { transform: `translate(calc(-50% + ${dx}px), calc(-50% + ${dy}px)) scale(0.12) rotate(${390 * loopDirection}deg)`, opacity: 0.2, offset: 1 }
    ], {
        duration: 1250,
        easing: 'cubic-bezier(0.42, 0, 0.16, 1)',
        fill: 'forwards'
    });

    animation.onfinish = arrive;
    animation.oncancel = arrive;
}

function showToast(text, type = 'success') {
    let toast = document.getElementById('toastNotification');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'toastNotification';
        toast.className = 'toast-popup';
        document.body.appendChild(toast);
    }
    toast.className = 'toast-popup show ' + (type === 'error' ? 'toast-error' : 'toast-success');
    toast.innerHTML = text;

    setTimeout(() => {
        toast.classList.remove('show');
    }, 3500);
}

function closeModal(e) {
    document.getElementById('productModalOverlay').classList.remove('active');
}

function closeModalDirect() {
    document.getElementById('productModalOverlay').classList.remove('active');
}

function adjustQty(change) {
    const input = document.getElementById('modalQtyInput');
    let current = parseInt(input.value) || 1;
    current += change;
    if (current < 1) current = 1;
    if (current > currentProductMaxStock) {
        alert('Rất tiếc, số lượng chọn đã đạt mức tối đa trong kho (' + currentProductMaxStock + ' cái)!');
        current = currentProductMaxStock;
    }
    input.value = current;
}
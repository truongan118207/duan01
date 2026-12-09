<?php
/**
 * Footer Module - Senior UI/UX Minimalist Standard
 */
?>

<!-- Lookbook Gợi Ý Phong Cách Phối Đồ -->
<?php if (empty($search_query) && empty($category_filter)): ?>
<section class="lookbook-section">
    <div class="lookbook-header">
        <span class="section-kicker">GỢI Ý PHỐI ĐỒ</span>
        <h2>Một vài cách kết hợp dễ mặc</h2>
        <p>Tham khảo cách phối trang phục theo từng nhu cầu.</p>
    </div>
    <div class="lookbook-grid">
        <div class="lookbook-card">
            <img src="https://images.unsplash.com/photo-1507679799987-c73779587ccf?w=600&h=400&fit=crop" alt="Smart Casual" loading="lazy">
            <div class="lookbook-overlay">
                <h4>Sơ mi và quần kaki</h4>
                <p>Một lựa chọn gọn gàng cho ngày làm việc.</p>
                <a href="index.php?gender=nam" class="btn-lookbook-link">Xem đồ nam <?= get_icon('chevron-right', '', 16) ?></a>
            </div>
        </div>
        <div class="lookbook-card">
            <img src="https://images.unsplash.com/photo-1516257984-b1b4d707412e?w=600&h=400&fit=crop" alt="Contemporary Minimalist" loading="lazy">
            <div class="lookbook-overlay">
                <h4>Đầm liền và blazer</h4>
                <p>Phối lớp nhẹ nhàng cho lịch trình trong ngày.</p>
                <a href="index.php?gender=nu" class="btn-lookbook-link">Xem đồ nữ <?= get_icon('chevron-right', '', 16) ?></a>
            </div>
        </div>
        <div class="lookbook-card">
            <img src="https://images.unsplash.com/photo-1503919545889-aef636e10ad4?w=600&h=400&fit=crop" alt="Kids Comfort" loading="lazy">
            <div class="lookbook-overlay">
                <h4>Trang phục thoải mái cho bé</h4>
                <p>Ưu tiên những món đồ dễ vận động và phối hợp.</p>
                <a href="index.php?gender=tre_em" class="btn-lookbook-link">Xem đồ trẻ em <?= get_icon('chevron-right', '', 16) ?></a>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Floating Action Hub -->
<div class="floating-action-hub">
    <button type="button" class="floating-btn btn-float-survey" onclick="openSurveyModal()" title="Tùy chỉnh khảo sát gu">
        <?= get_icon('sliders', '', 18) ?>
    </button>
    <a href="tel:0988123456" class="floating-btn btn-float-hotline" title="Gọi hotline">
        <?= get_icon('phone', '', 18) ?>
    </a>
    <button type="button" class="floating-btn btn-back-to-top" id="btnBackToTop" onclick="scrollToTop()" title="Cuộn lên đầu trang">
        <?= get_icon('arrow-up', '', 18) ?>
    </button>
</div>

<!-- Modern Footer -->
<footer class="modern-footer">
    <div class="footer-top-grid">
        <div class="footer-col">
            <div class="brand-logo-wrap" style="margin-bottom: 12px;">
                <div class="brand-text-block">
                    <span class="brand-title">FASHION STUDIO</span>
                    <span class="brand-subtitle">MINIMALIST & CONTEMPORARY</span>
                </div>
            </div>
            <p>Thời trang nam, nữ và trẻ em cho sinh hoạt hằng ngày.</p>
            <p class="footer-contact-item">
                <?= get_icon('tag', '', 14) ?>
                <span>Địa chỉ: 14D Đồng Chầm, Sóc Sơn, Hà Nội</span>
            </p>
            <p class="footer-contact-item">
                <?= get_icon('phone', '', 14) ?>
                <span>Hotline CSKH: <a href="tel:0988123456" class="footer-highlight-link">0988 123 456</a></span>
            </p>
        </div>

        <div class="footer-col">
            <h4>HỖ TRỢ KHÁCH HÀNG</h4>
            <ul class="footer-links-list">
                <li><a href="javascript:void(0)" onclick="openSurveyModal()">Khảo sát gu & đề xuất cá nhân</a></li>
                <li><a href="consult.php">Đăng ký tư vấn chọn trang phục</a></li>
                <li><a href="order_tracking.php">Tra cứu tình trạng đơn hàng</a></li>
                <li><a href="cart.php">Xem giỏ hàng & áp mã ưu đãi</a></li>
                <li><a href="contact.php">Liên hệ & gửi phản hồi</a></li>
            </ul>
        </div>

        <div class="footer-col">
            <h4>THÔNG TIN</h4>
            <ul class="footer-links-list">
                <li><a href="contact.php">Hỏi về chính sách bán hàng</a></li>
                <li><a href="admin/login.php">Cổng quản trị viên</a></li>
            </ul>
        </div>

        <div class="footer-col">
            <h4>PHƯƠNG THỨC THANH TOÁN</h4>
            <p>Hỗ trợ đa dạng các hình thức thanh toán an toàn:</p>
            <div class="payment-methods-strip">
                <span class="payment-pill">COD Tiền mặt</span>
                <span class="payment-pill">Thẻ ATM / Visa</span>
                <span class="payment-pill">Chuyển khoản QR</span>
            </div>
        </div>
    </div>

    <div class="footer-bottom-bar">
        <span>&copy; 2026 <b>Fashion Studio</b>. Bản quyền thuộc về thương hiệu thời trang online.</span>
    </div>
</footer>

<script src="cart.js"></script>
<script>
    // --- XỬ LÝ KHẢO SÁT TUỔI & GIỚI TÍNH (SURVEY MODAL) ---
    function openSurveyModal() {
        const overlay = document.getElementById('surveyModalOverlay');
        if (!overlay) return;

        // Đọc giá trị đã lưu
        const savedGender = localStorage.getItem('user_survey_gender') || '<?= $current_gender ?: "nam" ?>';
        const savedAge = localStorage.getItem('user_survey_age') || 'adult';

        const gRadio = document.querySelector(`input[name="survey_gender"][value="${savedGender}"]`);
        if (gRadio) gRadio.checked = true;

        const aRadio = document.querySelector(`input[name="survey_age"][value="${savedAge}"]`);
        if (aRadio) aRadio.checked = true;

        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeSurveyModal(e) {
        if (e.target.id === 'surveyModalOverlay') {
            closeSurveyModalDirect();
        }
    }

    function closeSurveyModalDirect() {
        const overlay = document.getElementById('surveyModalOverlay');
        if (overlay) overlay.classList.remove('active');
        document.body.style.overflow = '';
    }

    function submitSurvey(e) {
        e.preventDefault();
        const selectedGender = document.querySelector('input[name="survey_gender"]:checked')?.value || 'all';
        const selectedAge = document.querySelector('input[name="survey_age"]:checked')?.value || 'adult';

        localStorage.setItem('user_survey_gender', selectedGender);
        localStorage.setItem('user_survey_age', selectedAge);
        localStorage.setItem('user_survey_completed', 'true');

        document.cookie = `survey_gender=${selectedGender}; path=/; max-age=2592000`; // 30 ngày
        document.cookie = `survey_age=${selectedAge}; path=/; max-age=2592000`;

        closeSurveyModalDirect();

        // Chuyển hướng hoặc cập nhật URL param
        const url = new URL(window.location.href);
        if (selectedGender && selectedGender !== 'all') {
            url.searchParams.set('gender', selectedGender);
        } else {
            url.searchParams.delete('gender');
        }
        if (selectedAge) {
            url.searchParams.set('age', selectedAge);
        }
        window.location.href = url.toString();
    }

    function skipSurvey() {
        localStorage.setItem('user_survey_completed', 'true');
        closeSurveyModalDirect();
    }

    // Tự động mở khảo sát ở lần đầu truy cập trang chủ nếu chưa khảo sát
    document.addEventListener('DOMContentLoaded', () => {
        const completed = localStorage.getItem('user_survey_completed');
        const urlParams = new URLSearchParams(window.location.search);
        if (!completed && !urlParams.has('gender') && !urlParams.has('cat') && !urlParams.has('q')) {
            setTimeout(() => {
                openSurveyModal();
            }, 800);
        }
    });

    // --- DRAWER & THEME ---
    function openCategoryDrawer() {
        document.getElementById('categoryDrawer').classList.add('open');
        document.getElementById('drawerOverlay').classList.add('active');
    }
    function closeCategoryDrawer() {
        document.getElementById('categoryDrawer').classList.remove('open');
        document.getElementById('drawerOverlay').classList.remove('active');
    }

    const toggle = document.getElementById('darkModeToggle');
    if (localStorage.getItem('darkMode') === 'enabled') {
        document.body.classList.add('dark-mode');
        if (toggle) toggle.checked = true;
    }
    function toggleDarkMode(checkbox) {
        if (checkbox.checked) {
            document.body.classList.add('dark-mode');
            localStorage.setItem('darkMode', 'enabled');
        } else {
            document.body.classList.remove('dark-mode');
            localStorage.setItem('darkMode', 'disabled');
        }
    }

    // Toast
    const toast = document.getElementById('toastNotification');
    if (toast && toast.classList.contains('show')) {
        setTimeout(() => { toast.classList.remove('show'); }, 3500);
    }

    function copyVoucherCode(code) {
        navigator.clipboard.writeText(code).then(() => {
            showToast('Đã sao chép mã ưu đãi: ' + code, 'success');
        }).catch(() => {
            showToast('Đã lưu mã ' + code, 'success');
        });
    }

    // Sao chép mã từ pill nhỏ gọn & phản hồi visual
    function copyVoucherPill(btn, code) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(code);
        }
        showToast('Đã lưu mã ' + code + ' vào bộ nhớ tạm!', 'success');
        
        btn.classList.add('copied');
        const actionText = btn.querySelector('.csv-pill-action-text');
        const origText = actionText ? actionText.textContent : 'Lưu';
        if (actionText) actionText.textContent = 'Đã lưu';

        setTimeout(() => {
            btn.classList.remove('copied');
            if (actionText) actionText.textContent = origText;
        }, 2000);
    }

    // Đồng hồ đếm ngược Khung Giờ Sale thực tế
    function initSaleCountdown() {
        const hEl = document.getElementById('csvHours');
        const mEl = document.getElementById('csvMins');
        const sEl = document.getElementById('csvSecs');
        if (!hEl || !mEl || !sEl) return;

        // Đếm ngược đến cuối ngày hôm nay (23:59:59)
        function tick() {
            const now = new Date();
            const end = new Date();
            end.setHours(23, 59, 59, 999);
            let diff = Math.max(0, Math.floor((end - now) / 1000));

            const h = Math.floor(diff / 3600);
            const m = Math.floor((diff % 3600) / 60);
            const s = diff % 60;

            hEl.textContent = String(h).padStart(2, '0');
            mEl.textContent = String(m).padStart(2, '0');
            sEl.textContent = String(s).padStart(2, '0');
        }
        tick();
        setInterval(tick, 1000);
    }
    document.addEventListener('DOMContentLoaded', initSaleCountdown);

    // Wishlist
    function toggleWishlist(btn, prodId) {
        let wishlist = JSON.parse(localStorage.getItem('user_wishlist') || '[]');
        if (wishlist.includes(prodId)) {
            wishlist = wishlist.filter(id => id !== prodId);
            btn.classList.remove('active');
            showToast('Đã xóa khỏi danh sách yêu thích');
        } else {
            wishlist.push(prodId);
            btn.classList.add('active');
            showToast('Đã thêm vào danh sách yêu thích', 'success');
        }
        localStorage.setItem('user_wishlist', JSON.stringify(wishlist));
    }

    document.addEventListener('DOMContentLoaded', () => {
        const wishlist = JSON.parse(localStorage.getItem('user_wishlist') || '[]');
        document.querySelectorAll('.btn-wishlist').forEach(btn => {
            const onclickStr = btn.getAttribute('onclick') || '';
            const match = onclickStr.match(/\d+/);
            if (match && wishlist.includes(parseInt(match[0]))) {
                btn.classList.add('active');
            }
        });
    });

    // Back to top
    const btnBackToTop = document.getElementById('btnBackToTop');
    window.addEventListener('scroll', () => {
        if (!btnBackToTop) return;
        btnBackToTop.classList.toggle('show', window.scrollY > 300);
    });
    function scrollToTop() {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // Banner slider
    const banner = document.getElementById('bannerContainer');
    const slider3d = document.getElementById('bannerSlider');
    if (banner && slider3d) {
        let currentIndex = 0;
        const slides = document.querySelectorAll('.slide-3d');
        const dots = document.querySelectorAll('.dot');
        const progress = document.querySelector('.banner-progress span');
        const totalSlides = slides.length;
        let autoSlide;
        let touchStartX = 0;

        function changeSlide(newIndex) {
            slides.forEach((slide, idx) => {
                slide.classList.remove('active', 'prev-slide');
                if (idx === currentIndex) slide.classList.add('prev-slide');
            });
            currentIndex = (newIndex + totalSlides) % totalSlides;
            slides[currentIndex].classList.add('active');
            dots.forEach(dot => dot.classList.remove('active'));
            if (dots[currentIndex]) dots[currentIndex].classList.add('active');
            restartProgress();
        }

        function moveSlide(dir) { changeSlide(currentIndex + dir); }
        function currentSlide(index) { changeSlide(index); }
        window.moveSlide = moveSlide;
        window.currentSlide = currentSlide;

        function restartProgress() {
            if (!progress) return;
            progress.classList.remove('running');
            void progress.offsetWidth;
            progress.classList.add('running');
        }

        function startAutoSlide() {
            clearInterval(autoSlide);
            restartProgress();
            autoSlide = setInterval(() => moveSlide(1), 5000);
        }

        startAutoSlide();
        banner.addEventListener('mouseenter', () => clearInterval(autoSlide));
        banner.addEventListener('mouseleave', startAutoSlide);
        banner.addEventListener('focusin', () => clearInterval(autoSlide));
        banner.addEventListener('focusout', startAutoSlide);
        banner.addEventListener('touchstart', e => {
            touchStartX = e.changedTouches[0].clientX;
        }, { passive: true });
        banner.addEventListener('touchend', e => {
            const distance = e.changedTouches[0].clientX - touchStartX;
            if (Math.abs(distance) > 45) moveSlide(distance < 0 ? 1 : -1);
        }, { passive: true });
        document.addEventListener('keydown', e => {
            if (e.key === 'ArrowLeft') moveSlide(-1);
            if (e.key === 'ArrowRight') moveSlide(1);
        });
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) clearInterval(autoSlide);
            else startAutoSlide();
        });
    }

    // Hiệu ứng xuất hiện nhẹ khi cuộn trang
    document.addEventListener('DOMContentLoaded', () => {
        const revealTargets = document.querySelectorAll(
            '.about-section, .feature-box, .catalog-toolbar, .card, .lookbook-card, .review-card, .newsletter-box, .story-item'
        );
        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver(entries => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.12, rootMargin: '0px 0px -40px' });

            revealTargets.forEach((target, index) => {
                if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    target.classList.add('reveal-ready');
                    target.style.transitionDelay = `${Math.min(index % 8, 4) * 55}ms`;
                    observer.observe(target);
                }
            });
        }

        const header = document.querySelector('.header');
        if (header) {
            window.addEventListener('scroll', () => {
                header.classList.toggle('header-scrolled', window.scrollY > 20);
            }, { passive: true });
        }
    });

    // Autocomplete
    let searchDebounceTimer = null;
    const searchInput = document.getElementById('searchInput');
    const suggestionsBox = document.getElementById('searchSuggestionsBox');

    function handleSearchFocus() {
        if (!searchInput) return;
        if (searchInput.value.trim().length > 0) handleSearchInput(searchInput.value);
        else fetchSuggestions('');
    }

    function handleSearchInput(val) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(() => { fetchSuggestions(val.trim()); }, 180);
    }

    function fetchSuggestions(query) {
        if (!suggestionsBox) return;
        fetch('api/suggest.php?q=' + encodeURIComponent(query))
            .then(res => res.json())
            .then(data => renderSuggestions(data))
            .catch(() => {});
    }

    function renderSuggestions(data) {
        if (!suggestionsBox) return;
        const keywords = data.keywords || [];
        const products = data.products || [];

        if (keywords.length === 0 && products.length === 0) {
            suggestionsBox.innerHTML = '<div style="padding:12px 16px; text-align:center; color:var(--text-muted); font-size:13px;">Không tìm thấy sản phẩm phù hợp</div>';
            suggestionsBox.classList.add('active');
            return;
        }

        let html = '';
        if (keywords.length > 0) {
            html += '<div class="suggest-section"><div class="suggest-header">TỪ KHÓA GỢI Ý</div><div class="suggest-keywords-list">';
            keywords.forEach(kw => {
                html += `<a href="${kw.url}" class="suggest-kw-item"><span>${kw.title}</span></a>`;
            });
            html += '</div></div>';
        }

        if (products.length > 0) {
            html += '<div class="suggest-section"><div class="suggest-header">SẢN PHẨM PHÙ HỢP</div>';
            products.forEach(p => {
                const pJson = JSON.stringify(p).replace(/'/g, '&#39;').replace(/"/g, '&quot;');
                html += `<div class="suggest-prod-item" onclick="openProductFromSuggest(${pJson})">`;
                html += `<img src="${p.image}" class="suggest-prod-img" onerror="this.src='https://images.unsplash.com/photo-1521572267360-ee0c2909d518?w=80&h=80&fit=crop'">`;
                html += `<div class="suggest-prod-info"><div class="suggest-prod-name">${p.name}</div><div class="suggest-prod-price">${p.price_text}</div></div>`;
                html += `<button type="button" class="btn btn-cart" style="padding:4px 10px; font-size:12px; margin:0; border-radius:6px;" onclick="event.stopPropagation(); openModal(${pJson}, 'cart')">Mua</button>`;
                html += `</div>`;
            });
            html += '</div>';
        }

        suggestionsBox.innerHTML = html;
        suggestionsBox.classList.add('active');
    }

    function openProductFromSuggest(product) {
        if (typeof openModal === 'function') openModal(product, 'view');
        if (suggestionsBox) suggestionsBox.classList.remove('active');
    }

    document.addEventListener('click', (e) => {
        const searchBar = document.getElementById('searchBarForm');
        if (searchBar && !searchBar.contains(e.target)) {
            if (suggestionsBox) suggestionsBox.classList.remove('active');
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (suggestionsBox) suggestionsBox.classList.remove('active');
            closeSurveyModalDirect();
        }
    });
</script>

<?php require_once __DIR__ . '/consultation-chat.php'; ?>
</body>
</html>


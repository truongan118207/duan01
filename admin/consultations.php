<?php
require_once '../config/db.php';
require_once 'auth.php';
require_once 'includes/functions.php';

$csrfToken = admin_csrf_token();
$initialTicketId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$initialTicketId = $initialTicketId && $initialTicketId > 0 ? (int)$initialTicketId : 0;
$page_title = 'Tư vấn trực tiếp';
$adminBodyClass = 'consultation-admin-theme';
include 'includes/header.php';
include 'includes/sidebar.php';
?>
<main class="admin-main consultation-main">
    <div class="page-heading">
        <div>
            <h1>Tư vấn trực tiếp</h1>
            <p>Quản lý phiếu, trao đổi với khách và gợi ý sản phẩm trong cùng một màn hình.</p>
        </div>
    </div>

    <section class="consultation-desk" id="consultationDesk"
        data-csrf-token="<?= admin_e($csrfToken) ?>"
        data-sync-endpoint="../api/chat_sync.php"
        data-initial-ticket="<?= $initialTicketId ?>">
        <aside class="consultation-pane consultation-ticket-pane" aria-labelledby="ticketListTitle">
            <div class="consultation-pane-heading">
                <div>
                    <h2 id="ticketListTitle">Phiếu tư vấn</h2>
                    <span class="consultation-subtitle" id="ticketCount">Đang tải danh sách</span>
                </div>
                <button class="consultation-icon-button" id="refreshTickets" type="button" aria-label="Làm mới danh sách" title="Làm mới">
                    <i data-lucide="refresh-cw"></i>
                </button>
            </div>
            <label class="consultation-search">
                <i data-lucide="search" aria-hidden="true"></i>
                <span class="visually-hidden">Tìm theo mã, tên, số điện thoại hoặc phong cách</span>
                <input id="ticketSearch" type="search" maxlength="100" placeholder="Tìm mã, tên, số điện thoại">
            </label>
            <label class="visually-hidden" for="ticketStatusFilter">Lọc trạng thái phiếu</label>
            <select class="consultation-control" id="ticketStatusFilter">
                <option value="">Tất cả phiếu</option>
                <option value="pending">Chờ trả lời</option>
                <option value="active">Đang chat</option>
                <option value="closed">Đã đóng</option>
            </select>
            <div class="consultation-ticket-list" id="consultationTickets" aria-live="polite">
                <p class="consultation-empty">Đang tải phiếu tư vấn...</p>
            </div>
        </aside>

        <section class="consultation-pane consultation-chat-pane" aria-label="Khung chat">
            <div class="consultation-chat-empty" id="consultationChatEmpty">
                <i data-lucide="messages-square" aria-hidden="true"></i>
                <h2>Chọn một phiếu tư vấn</h2>
                <p>Lịch sử trao đổi và thông tin khách hàng sẽ hiển thị tại đây.</p>
            </div>
            <div class="consultation-chat-view" id="consultationChatView" hidden>
                <header class="consultation-chat-toolbar">
                    <div class="consultation-chat-title">
                        <strong id="activeCustomerName">Khách hàng</strong>
                        <span id="activeTicketCode"></span>
                    </div>
                    <div class="consultation-chat-actions">
                        <label class="visually-hidden" for="activeTicketStatus">Trạng thái phiếu</label>
                        <select class="consultation-control consultation-status-select" id="activeTicketStatus">
                            <option value="pending">Chờ trả lời</option>
                            <option value="active">Đang chat</option>
                            <option value="closed">Đã đóng</option>
                        </select>
                        <button class="consultation-secondary-button" id="copyConsultationLink" type="button">
                            <i data-lucide="copy" aria-hidden="true"></i><span>Copy link</span>
                        </button>
                    </div>
                </header>
                <div class="consultation-message-list" id="consultationMessages" aria-live="polite" aria-relevant="additions text"></div>
                <form class="consultation-reply-form" id="consultationReplyForm">
                    <label class="visually-hidden" for="consultationReplyInput">Tin nhắn trả lời</label>
                    <textarea id="consultationReplyInput" maxlength="2000" rows="2" placeholder="Viết phản hồi cho khách..." disabled></textarea>
                    <div class="consultation-reply-footer">
                        <div class="consultation-selected-products" id="selectedConsultationProducts" aria-live="polite"></div>
                        <div class="consultation-send-row">
                            <span class="consultation-inline-status" id="consultationActionStatus" role="status" aria-live="polite"></span>
                            <button class="consultation-primary-button" id="sendConsultationReply" type="submit" disabled>
                                <i data-lucide="send" aria-hidden="true"></i><span>Gửi phản hồi</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </section>

        <aside class="consultation-pane consultation-profile-pane" aria-label="Hồ sơ khách hàng và sản phẩm">
            <section class="consultation-profile-section">
                <div class="consultation-pane-heading">
                    <div>
                        <h2>Hồ sơ khách</h2>
                        <span class="consultation-subtitle">Thông tin từ yêu cầu tư vấn</span>
                    </div>
                </div>
                <dl class="consultation-profile-grid" id="consultationProfile">
                    <div><dt>Chiều cao</dt><dd>—</dd></div>
                    <div><dt>Cân nặng</dt><dd>—</dd></div>
                    <div><dt>Phong cách</dt><dd>—</dd></div>
                    <div><dt>Ngân sách</dt><dd>—</dd></div>
                    <div class="consultation-profile-contact"><dt>SĐT / Zalo</dt><dd>—</dd></div>
                </dl>
                <a class="consultation-secondary-button consultation-zalo-link" id="openCustomerZalo" href="#" target="_blank" rel="noopener noreferrer" hidden>
                    <i data-lucide="external-link" aria-hidden="true"></i><span>Mở Zalo</span>
                </a>
            </section>

            <section class="consultation-profile-section consultation-product-section">
                <div class="consultation-pane-heading">
                    <div>
                        <h2>Gợi ý sản phẩm</h2>
                        <span class="consultation-subtitle">Tìm theo tên hoặc mã sản phẩm</span>
                    </div>
                </div>
                <label class="consultation-search">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <span class="visually-hidden">Tìm sản phẩm</span>
                    <input id="productSearch" type="search" maxlength="100" placeholder="Tên hoặc mã sản phẩm">
                </label>
                <div class="consultation-product-results" id="consultationProductResults" aria-live="polite"></div>
            </section>

            <section class="consultation-profile-section consultation-note-section">
                <label for="consultationAdminNote">Ghi chú nội bộ</label>
                <textarea class="consultation-control consultation-note" id="consultationAdminNote" rows="3" maxlength="5000" placeholder="Ghi chú riêng cho shop..." disabled></textarea>
                <button class="consultation-secondary-button" id="saveConsultationNote" type="button" disabled>
                    <i data-lucide="save" aria-hidden="true"></i><span>Lưu ghi chú</span>
                </button>
            </section>
        </aside>
    </section>
    <div class="consultation-toast" id="consultationToast" role="status" aria-live="polite"></div>
</main>
<script src="assets/js/consultations.js?v=<?= file_exists(__DIR__ . '/assets/js/consultations.js') ? filemtime(__DIR__ . '/assets/js/consultations.js') : time() ?>" defer></script>
<script>if (window.lucide) lucide.createIcons({attrs:{'stroke-width':1.5}});</script>
</body>
</html>

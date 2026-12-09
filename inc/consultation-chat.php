<?php
$consultChatBasePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$consultChatEndpoint = $consultChatBasePath . '/api/chat_sync.php';
?>
<div class="consult-chat-widget" id="consultationChatWidget" data-endpoint="<?= htmlspecialchars($consultChatEndpoint, ENT_QUOTES, 'UTF-8') ?>">
    <button class="consult-chat-launcher" id="consultationChatLauncher" type="button" aria-expanded="false" aria-controls="consultationChatPanel">
        <?= get_icon('message-circle', '', 20) ?>
        <span>Hỗ trợ tư vấn</span>
        <span class="consult-chat-unread" id="consultationChatUnread" aria-label="Tin nhắn chưa đọc" hidden></span>
    </button>

    <section class="consult-chat-panel" id="consultationChatPanel" role="dialog" aria-modal="false" aria-labelledby="consultationChatTitle" hidden>
        <header class="consult-chat-header">
            <div>
                <h2 id="consultationChatTitle">Tư vấn cùng Fashion Studio</h2>
                <p class="consult-chat-presence" id="consultationChatPresence" aria-live="polite">Shop sẽ phản hồi tại đây</p>
            </div>
            <button class="consult-chat-close" id="consultationChatClose" type="button" aria-label="Thu nhỏ khung chat">
                <?= get_icon('x', '', 18) ?>
            </button>
        </header>

        <div class="consult-chat-code" id="consultationChatCode" hidden></div>
        <div class="consult-chat-messages" id="consultationChatMessages" aria-live="polite" aria-relevant="additions text">
            <p class="consult-chat-empty" id="consultationChatEmpty">Gửi thông số để shop tư vấn mẫu và chọn size phù hợp.</p>
        </div>

        <a class="consult-chat-start" id="consultationChatStart" href="consult.php">Gửi yêu cầu tư vấn</a>
        <form class="consult-chat-compose" id="consultationChatForm" hidden>
            <label class="visually-hidden" for="consultationChatInput">Tin nhắn của bạn</label>
            <textarea id="consultationChatInput" name="message" rows="2" maxlength="2000" placeholder="Viết tin nhắn..." required></textarea>
            <button type="submit" id="consultationChatSend">
                <?= get_icon('chevron-right', '', 16) ?>
                <span>Gửi</span>
            </button>
        </form>
        <p class="consult-chat-status" id="consultationChatStatus" role="status" aria-live="polite"></p>
        <button class="consult-chat-share" id="consultationChatShare" type="button" hidden>Chia sẻ mã hội thoại</button>
    </section>
</div>
<script src="consultation-chat.js?v=<?= filemtime(__DIR__ . '/../consultation-chat.js') ?>" defer></script>

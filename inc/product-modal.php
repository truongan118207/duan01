<?php
/**
 * Product Option Modal - Clean Minimalist UI
 */
?>
<div class="modal-overlay" id="productModalOverlay" onclick="closeModal(event)">
    <div class="product-modal" id="productModalContent" onclick="event.stopPropagation()">
        <button type="button" class="modal-close" onclick="closeModalDirect()" aria-label="Đóng cửa sổ">
            <?= get_icon('x', '', 18) ?>
        </button>

        <form method="POST" id="modalForm">
            <input type="hidden" name="product_id" id="modalProductId">
            <input type="hidden" name="size" id="modalSelectedSize">
            <input type="hidden" name="color" id="modalSelectedColor">

            <div class="modal-header">
                <img id="modalImg" src="" alt="Product">
                <div class="modal-prod-info">
                    <h4 id="modalName">Tên sản phẩm</h4>
                    <div class="modal-price" id="modalPrice">0 đ</div>
                    <div class="modal-stock" id="modalStockText">Kho: 0</div>
                </div>
            </div>

            <div class="modal-body">
                <div id="modalDescription" class="modal-desc-text"></div>

                <div class="option-section-title">Kích cỡ (Size):</div>
                <div class="pill-group" id="modalSizePills"></div>

                <div class="option-section-title">Màu sắc:</div>
                <div class="pill-group" id="modalColorPills"></div>

                <div class="quantity-control">
                    <span>Số lượng:</span>
                    <div class="qty-btns">
                        <button type="button" onclick="adjustQty(-1)" aria-label="Giảm">-</button>
                        <input type="text" name="quantity" id="modalQtyInput" value="1" readonly>
                        <button type="button" onclick="adjustQty(1)" aria-label="Tăng">+</button>
                    </div>
                </div>
            </div>

            <div class="modal-footer" id="modalFooterBtns"></div>
        </form>
    </div>
</div>


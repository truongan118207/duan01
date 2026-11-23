<?php
/**
 * Modal Khảo Sát Tuổi & Giới Tính - Senior UI/UX Minimalist Standard
 */
?>
<div class="survey-modal-overlay" id="surveyModalOverlay" onclick="closeSurveyModal(event)">
    <div class="survey-modal-card" id="surveyModalCard" onclick="event.stopPropagation()">
        <button type="button" class="survey-modal-close" onclick="closeSurveyModalDirect()" aria-label="Đóng khảo sát">
            <?= get_icon('x', '', 18) ?>
        </button>

        <div class="survey-modal-header">
            <span class="survey-badge">
                <?= get_icon('sliders', '', 14) ?>
                <span>Cá Nhân Hóa Trải Nghiệm</span>
            </span>
            <h3 class="survey-title">Bạn Đang Tìm Kiếm Trang Phục Cho Ai?</h3>
            <p class="survey-desc">Lựa chọn giới tính và độ tuổi để hệ thống ưu tiên đề xuất các thiết kế phù hợp nhất với phong cách của bạn.</p>
        </div>

        <form id="surveyForm" onsubmit="submitSurvey(event)">
            <!-- Bước 1: Chọn Giới Tính -->
            <div class="survey-section">
                <label class="survey-label">1. Đối tượng thời trang ưu tiên</label>
                <div class="survey-gender-grid">
                    <label class="survey-card-option">
                        <input type="radio" name="survey_gender" value="nam" checked>
                        <div class="survey-card-content">
                            <div class="survey-card-icon">
                                <?= get_icon('user', '', 20) ?>
                            </div>
                            <div class="survey-card-info">
                                <span class="survey-card-title">Thời Trang Nam</span>
                                <span class="survey-card-sub">Sơ mi, Polo, Jean, Bomber</span>
                            </div>
                            <div class="survey-check-dot">
                                <?= get_icon('check', '', 12) ?>
                            </div>
                        </div>
                    </label>

                    <label class="survey-card-option">
                        <input type="radio" name="survey_gender" value="nu">
                        <div class="survey-card-content">
                            <div class="survey-card-icon">
                                <?= get_icon('sparkles', '', 20) ?>
                            </div>
                            <div class="survey-card-info">
                                <span class="survey-card-title">Thời Trang Nữ</span>
                                <span class="survey-card-sub">Đầm váy, Sơ mi lụa, Blazer</span>
                            </div>
                            <div class="survey-check-dot">
                                <?= get_icon('check', '', 12) ?>
                            </div>
                        </div>
                    </label>

                    <label class="survey-card-option">
                        <input type="radio" name="survey_gender" value="tre_em">
                        <div class="survey-card-content">
                            <div class="survey-card-icon">
                                <?= get_icon('package', '', 20) ?>
                            </div>
                            <div class="survey-card-info">
                                <span class="survey-card-title">Thời Trang Trẻ Em</span>
                                <span class="survey-card-sub">Bé trai, Bé gái, Organic cotton</span>
                            </div>
                            <div class="survey-check-dot">
                                <?= get_icon('check', '', 12) ?>
                            </div>
                        </div>
                    </label>

                    <label class="survey-card-option">
                        <input type="radio" name="survey_gender" value="all">
                        <div class="survey-card-content">
                            <div class="survey-card-icon">
                                <?= get_icon('grid', '', 20) ?>
                            </div>
                            <div class="survey-card-info">
                                <span class="survey-card-title">Tất Cả Sản Phẩm</span>
                                <span class="survey-card-sub">Xem trọn vẹn toàn bộ bộ sưu tập</span>
                            </div>
                            <div class="survey-check-dot">
                                <?= get_icon('check', '', 12) ?>
                            </div>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Bước 2: Chọn Nhóm Tuổi -->
            <div class="survey-section" style="margin-top: 20px;">
                <label class="survey-label">2. Nhóm tuổi mong muốn</label>
                <div class="survey-age-pills">
                    <label class="survey-age-item">
                        <input type="radio" name="survey_age" value="kids">
                        <span class="age-pill-btn">Dưới 18 tuổi (Học sinh / Trẻ em)</span>
                    </label>
                    <label class="survey-age-item">
                        <input type="radio" name="survey_age" value="young">
                        <span class="age-pill-btn">18 - 25 tuổi (Giới trẻ năng động)</span>
                    </label>
                    <label class="survey-age-item">
                        <input type="radio" name="survey_age" value="adult" checked>
                        <span class="age-pill-btn">26 - 40 tuổi (Công sở & Thanh lịch)</span>
                    </label>
                    <label class="survey-age-item">
                        <input type="radio" name="survey_age" value="mature">
                        <span class="age-pill-btn">Trên 40 tuổi (Trung niên đĩnh đạc)</span>
                    </label>
                </div>
            </div>

            <div class="survey-footer">
                <button type="submit" class="btn-survey-submit">
                    <?= get_icon('check', '', 16) ?>
                    <span>Áp Dụng Tùy Chọn & Khám Phá</span>
                </button>
                <button type="button" class="btn-survey-skip" onclick="skipSurvey()">
                    <span>Bỏ qua khảo sát, xem tất cả</span>
                </button>
            </div>
        </form>
    </div>
</div>


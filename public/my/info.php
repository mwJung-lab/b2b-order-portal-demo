<?php
declare(strict_types=1);

/**
 * 내정보 화면
 *  - info.php            : 화면(View)
 *  - op/infoData.php     : 최초 진입 데이터 (최신 계정 정보 + 등록 카드)
 *  - op/passwordExec.php : AJAX 비밀번호 변경
 *  - op/cardExec.php     : AJAX 카드 등록·삭제
 *  - op/_cardList.php    : 카드 목록 조각 (최초 렌더링·AJAX 공용)
 *  - op/infoScript.js    : 화면 스크립트
 */

require __DIR__ . '/../../bootstrap.php';

$user = require_login();
require __DIR__ . '/op/infoData.php';

$pageTitle   = '내정보';
$activeNav   = 'my';
$pageScripts = ['/my/op/infoScript.js'];

include __DIR__ . '/../inc/head.php';
include __DIR__ . '/../inc/top.php';
?>
<main class="container">
  <div class="page-head">
    <h1>내정보</h1>
    <p class="muted">계정 정보와 비밀번호, 결제 카드를 관리합니다.</p>
  </div>

  <div class="my-grid">
    <section class="panel" aria-labelledby="account-title">
      <h2 id="account-title" class="panel-title">계정 정보</h2>
      <dl class="detail-info">
        <dt>회사명</dt><dd><?= e($account['company_name'] ?? '') ?></dd>
        <dt>사업자번호</dt><dd><?= e($account['biz_no'] ?? '') ?></dd>
        <dt>담당자</dt><dd><?= e($account['name'] ?? '') ?></dd>
        <dt>아이디</dt><dd><?= e($account['login_id'] ?? '') ?></dd>
        <dt>예치금</dt><dd><strong><?= money($account['balance'] ?? 0) ?></strong>원</dd>
      </dl>
      <?php if ($accountError !== ''): ?>
        <p class="hint">최신 정보를 불러오지 못해 로그인 시점 정보를 표시합니다.</p>
      <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="password-title">
      <h2 id="password-title" class="panel-title">비밀번호 변경</h2>
      <form id="password-form" novalidate>
        <!-- 브라우저 비밀번호 관리자가 어느 계정의 비밀번호인지 알 수 있도록 아이디를 함께 둔다 -->
        <input type="text" name="username" value="<?= e($account['login_id'] ?? '') ?>" autocomplete="username" hidden>
        <label class="field">
          <span>현재 비밀번호</span>
          <input type="password" name="current_password" autocomplete="current-password" required>
        </label>
        <label class="field">
          <span>새 비밀번호</span>
          <input type="password" name="new_password" autocomplete="new-password" minlength="<?= AccountApi::PASSWORD_MIN ?>" maxlength="<?= AccountApi::PASSWORD_MAX ?>" required aria-describedby="pw-rule">
        </label>
        <label class="field">
          <span>새 비밀번호 확인</span>
          <input type="password" name="new_password_confirm" autocomplete="new-password" required>
        </label>
        <p id="pw-rule" class="hint">영문·숫자·특수문자 중 2종류 이상 10자, 3종류는 8자 이상. 아이디 포함 불가.</p>
        <p class="form-error" role="alert" hidden></p>
        <button class="btn btn-primary" type="submit">비밀번호 변경</button>
      </form>
    </section>
  </div>

  <section class="panel card-panel" aria-labelledby="card-title">
    <div class="panel-head">
      <h2 id="card-title" class="panel-title">결제 카드</h2>
      <button id="card-open" type="button" class="btn btn-sm btn-primary"<?= count($cards['cards']) >= CardApi::MAX_CARDS ? ' disabled' : '' ?>>+ 카드 등록</button>
    </div>

    <form id="card-form" class="card-form" hidden novalidate autocomplete="off">
      <div class="card-form-grid">
        <label class="field field-wide">
          <span>카드번호</span>
          <input name="card_no" inputmode="numeric" placeholder="0000 0000 0000 0000" maxlength="19" required>
        </label>
        <label class="field">
          <span>유효기간</span>
          <input name="expiry" inputmode="numeric" placeholder="MM/YY" maxlength="5" required>
        </label>
        <label class="field">
          <span>비밀번호 앞 2자리</span>
          <input type="password" name="card_pw2" inputmode="numeric" maxlength="2" placeholder="••" required>
        </label>
        <label class="field">
          <span>생년월일 6자리 / 사업자번호</span>
          <input name="owner_id" inputmode="numeric" maxlength="12" placeholder="YYMMDD 또는 10자리" required>
        </label>
        <label class="field">
          <span>카드 별칭 (선택)</span>
          <input name="card_name" maxlength="20" placeholder="예: 구매팀 법인카드">
        </label>
      </div>
      <p class="hint">카드번호는 카드사 인증에만 사용되고 저장되지 않습니다. 테스트 번호: <code>4111 1111 1111 1111</code> (인증 실패 테스트: <code>4000 0000 0000 0002</code>)</p>
      <p class="form-error" role="alert" hidden></p>
      <div class="form-actions">
        <button type="button" class="btn" data-action="cancel">취소</button>
        <button type="submit" class="btn btn-primary">등록</button>
      </div>
    </form>

    <div id="card-area" aria-live="polite">
      <?php include __DIR__ . '/op/_cardList.php'; ?>
    </div>
  </section>
</main>
<?php include __DIR__ . '/../inc/bottom.php';

<?php
/**
 * 공통 상단 영역
 * @var array  $user       require_login() 결과
 * @var string $activeNav  현재 메뉴 키
 */
defined('APP_ROOT') || exit;

$navItems = [
    'order'      => ['label' => '상품 주문', 'href' => '/order/list.php'],
    'basket'     => ['label' => '장바구니', 'href' => '/basket/list.php'],
    'ordersheet' => ['label' => '발주서 주문', 'href' => '/ordersheet/list.php'],
    'history'    => ['label' => '주문내역', 'href' => '/history/list.php'],
    'supplier'   => ['label' => '공급자관리', 'href' => '/supplier/list.php'],
    'my'         => ['label' => '내정보', 'href' => '/my/info.php'],
];
$cartCount = cart_count();
?>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="/order/list.php">B2B<span>Order</span></a>
    <?php if (!Config::isProd()): ?>
      <span class="env-badge"><?= e(strtoupper(Config::get('env'))) ?></span>
    <?php endif; ?>

    <nav class="nav">
      <?php foreach ($navItems as $key => $item): ?>
        <a href="<?= e($item['href']) ?>" class="nav-link<?= ($activeNav ?? '') === $key ? ' is-active' : '' ?>">
          <?= e($item['label']) ?>
          <?php if ($key === 'basket'): ?>
            <em id="cart-badge" class="badge"<?= $cartCount > 0 ? '' : ' hidden' ?>><?= $cartCount > 99 ? '99+' : $cartCount ?></em>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="topbar-right">
      <a class="company" href="/my/info.php"><?= e($user['company_name'] ?? '') ?></a>
      <span class="balance">예치금 <strong><?= money($user['balance'] ?? 0) ?></strong>원</span>
      <form method="post" action="/logout.php">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <button class="btn btn-ghost btn-sm" type="submit">로그아웃</button>
      </form>
    </div>
  </div>
</header>

<?php
/**
 * 상품 카드 + 페이지네이션 조각
 * @var array $page  ProductApi::page() 결과
 *
 * 이벤트는 onclick 인라인 대신 data-* 속성 + 이벤트 위임(listScript.js)으로 처리한다.
 * → 상품명에 따옴표가 들어가도 JS 문자열이 깨지지 않고, XSS 여지도 줄어든다.
 */
defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단
?>
<?php if ($page['error'] !== ''): ?>
  <div class="empty"><p><?= e($page['error']) ?></p></div>
<?php elseif ($page['items'] === []): ?>
  <div class="empty"><p>검색 결과가 없습니다.</p></div>
<?php else: ?>
  <p class="result-count">총 <strong><?= money($page['total']) ?></strong>개 상품</p>

  <div class="product-grid">
    <?php foreach ($page['items'] as $p):
        $soldOut   = empty($p['in_stock']);
        $basketQty = (int) ($p['basket_qty'] ?? 0);
        $discount  = (int) $p['list_price'] > (int) $p['unit_price'];
    ?>
      <article class="product-card<?= $soldOut ? ' is-soldout' : '' ?>" data-product-id="<?= e($p['product_id']) ?>">
        <div class="product-thumb" aria-hidden="true">
          <span><?= e(mb_substr((string) $p['vendor_name'], 0, 2)) ?></span>
          <?php if (!empty($p['tag'])): ?><em class="tag"><?= e($p['tag']) ?></em><?php endif; ?>
          <em class="in-basket"<?= $basketQty > 0 ? '' : ' hidden' ?>>담김 <b><?= money($basketQty) ?></b></em>
          <?php if ($soldOut): ?><strong class="soldout-cover">품절</strong><?php endif; ?>
        </div>

        <div class="product-body">
          <p class="product-meta"><?= e($p['category']) ?> · <?= e($p['vendor_name']) ?></p>
          <h3 class="product-name"><?= e($p['name']) ?></h3>
          <p class="product-price">
            <?php if ($discount): ?><s><?= money($p['list_price']) ?>원</s><?php endif; ?>
            <strong><?= money($p['unit_price']) ?></strong>원
          </p>

          <div class="qty-presets">
            <?php foreach ([5, 10, 50] as $n): ?>
              <button type="button" class="chip" data-action="preset" data-qty="<?= $n ?>"<?= $soldOut ? ' disabled' : '' ?>><?= $n ?>개</button>
            <?php endforeach; ?>
          </div>

          <div class="qty-row">
            <input type="number" class="qty-input" value="1" min="1" max="<?= BasketApi::MAX_QTY ?>" aria-label="수량"<?= $soldOut ? ' disabled' : '' ?>>
            <button type="button" class="btn btn-primary btn-sm" data-action="add"<?= $soldOut ? ' disabled' : '' ?>>
              <?= $soldOut ? '품절' : '담기' ?>
            </button>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>

  <?php if ($page['total_page'] > 1): ?>
    <nav class="pagination" aria-label="페이지">
      <?php for ($i = max(1, $page['page'] - 4), $last = min($page['total_page'], $page['page'] + 4); $i <= $last; $i++): ?>
        <button type="button" class="page-btn<?= $i === $page['page'] ? ' is-active' : '' ?>" data-page="<?= $i ?>"<?= $i === $page['page'] ? ' aria-current="page"' : '' ?>><?= $i ?></button>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>

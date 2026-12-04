<?php
declare(strict_types=1);

/**
 * AJAX: 결제 카드 등록 / 삭제
 * 요청: { action: 'add', card_no, expiry, owner_id, card_pw2, card_name }
 *       { action: 'remove', card_id }
 * 응답: { html, count }  — html 은 _cardList.php 렌더링 결과
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$req    = request_json();
$action = (string) ($req['action'] ?? '');

if ($action === 'add') {
    [$card, $error] = CardApi::validate($req);
    if ($card === null) {
        json_error($error, 422);
    }

    $data = api_data(CardApi::add($user['user_id'], $card), '카드를 등록하지 못했습니다.');
    // 카드번호는 뒤 4자리만 기록
    Logger::info('audit', '카드 등록', ['user_id' => $user['user_id'], 'last4' => substr($card['card_no'], -4)]);
} elseif ($action === 'remove') {
    $cardId = (string) ($req['card_id'] ?? '');
    if (!CardApi::isCardId($cardId)) {
        json_error('카드 정보가 올바르지 않습니다.', 422);
    }

    $data = api_data(CardApi::remove($user['user_id'], $cardId), '카드를 삭제하지 못했습니다.');
    Logger::info('audit', '카드 삭제', ['user_id' => $user['user_id'], 'card_id' => $cardId]);
} else {
    json_error('잘못된 요청입니다.', 400);
}

$cards = ['cards' => is_array($data) ? $data : [], 'error' => ''];

ob_start();
include __DIR__ . '/_cardList.php';

json_ok([
    'html'  => ob_get_clean(),
    'count' => count($cards['cards']),
    'max'   => CardApi::MAX_CARDS,
]);

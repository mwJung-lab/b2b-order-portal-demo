<?php
declare(strict_types=1);

/**
 * Mock Backend API
 *  - 실제 백엔드(Java/Spring 등)를 대신해 같은 응답 규격 { code, message, data } 를 흉내 낸다.
 *  - 실행:  php -S 127.0.0.1:8081 mock-api/router.php
 *  - 읽기 전용 데이터: mock-api/data/*.json
 *  - 상태 데이터(장바구니·결제·주문내역): mock-api/storage/  (git 제외)
 *    주문내역은 처음 조회할 때 사용자별 샘플 주문을 만들어 두고, 이후 결제가 생기면 앞에 쌓인다.
 *
 *  테스트용 시나리오
 *   - 상품 검색어 "error"     → 백엔드 500 오류
 *   - 카드 "한도초과 테스트카드" → 결제 실패
 */

require __DIR__ . '/../lib/Env.php';
Env::load(__DIR__ . '/../.env');
date_default_timezone_set((string) Env::get('APP_TIMEZONE', 'Asia/Seoul'));

const DATA_DIR    = __DIR__ . '/data';
const STORAGE_DIR = __DIR__ . '/storage';
const MAX_QTY     = 9999;
// const 는 실행 순서대로 정의되므로 라우팅(match)보다 위에 둔다
const ORDER_STATUSES = ['PAID', 'CANCELED'];
const MAX_CARDS      = 5;
const PW_MAX_FAIL    = 5;   // 현재 비밀번호 연속 오류 허용 횟수
const PW_LOCK_SECS   = 300; // 초과 시 잠금 시간(초)
const ORDERSHEET_MAX_LINES = 300;
const SUPPLIER_STATUSES =['PENDING', 'APPROVED', 'REJECTED'];
const REQUIRED_DOCS     = ['BIZ_REG', 'BANKBOOK'];        // 승인에 필요한 서류
const DOC_TYPES         = ['BIZ_REG', 'BANKBOOK', 'ETC'];
const FILE_MAX_BYTES    = 5 * 1024 * 1024;
const FILE_MAX_COUNT    = 10;
const SPLIT_COUNTS      = [2, 3];      // 분할 횟수
const SPLIT_MIN_AMOUNT  = 10000;       // 회차별 최소 금액
const CARD_DEFAULT_LIMIT = 3000000;    // 승인한도 정보가 없는 카드의 1회 승인한도
const FILE_MIMES        = ['application/pdf', 'image/png', 'image/jpeg'];

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    fail('E405', 'POST 만 지원합니다.', 405);
}
if (!hash_equals((string) Env::get('API_KEY', ''), (string) ($_SERVER['HTTP_X_API_KEY'] ?? ''))) {
    fail('E403', 'API 인증 키가 올바르지 않습니다.', 403);
}

$body = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($body)) {
    fail('E400', 'JSON 본문이 올바르지 않습니다.');
}

usleep(random_int(50, 200) * 1000); // 네트워크 지연 흉내

match (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)) {
    '/v1/auth/login'      => auth_login($body),
    '/v1/auth/sso-user'   => auth_sso_user($body),
    '/v1/vendors'         => ok(load_data('vendors')),
    '/v1/products/search' => products_search($body),
    '/v1/basket/list'     => ok(basket_view(user_id($body))),
    '/v1/basket/add'      => basket_add($body),
    '/v1/basket/update'   => basket_update($body),
    '/v1/basket/remove'   => basket_remove($body),
    '/v1/basket/bulk-add' => basket_bulk_add($body),
    '/v1/ordersheet/validate' => ok(ordersheet_check(user_id($body), $body['lines'] ?? [])),
    '/v1/account/me'      => auth_sso_user($body),
    '/v1/account/password'=> account_password($body),
    '/v1/cards'           => ok(array_map('public_card', cards_of(user_id($body)))),
    '/v1/cards/add'       => cards_add($body),
    '/v1/cards/remove'    => cards_remove($body),
    '/v1/bank/holder'     => ok(['holder' => bank_holder($body)]),
    '/v1/suppliers/search'       => suppliers_search($body),
    '/v1/suppliers/detail'       => ok(supplier_public(supplier_find($body)[0])),
    '/v1/suppliers/save'         => suppliers_save($body),
    '/v1/suppliers/remove'       => suppliers_remove($body),
    '/v1/suppliers/review'       => suppliers_review($body),
    '/v1/suppliers/files/add'    => supplier_files_add($body),
    '/v1/suppliers/files/get'    => supplier_files_get($body),
    '/v1/suppliers/files/remove' => supplier_files_remove($body),
    '/v1/payments/options' => payments_options($body),
    '/v1/payments/basket' => payments_basket($body),
    '/v1/orders/search'   => orders_search($body),
    '/v1/orders/detail'   => orders_detail($body),
    default               => fail('E404', '존재하지 않는 API 입니다.', 404),
};

/* ───────────── 공통 ───────────── */

function respond(int $http, string $code, string $message, mixed $data = null): never
{
    http_response_code($http);
    echo json_encode(['code' => $code, 'message' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function ok(mixed $data = null): never
{
    respond(200, '0000', 'OK', $data);
}

function fail(string $code, string $message, int $http = 400): never
{
    respond($http, $code, $message);
}

function load_data(string $name): array
{
    return json_decode((string) file_get_contents(DATA_DIR . "/{$name}.json"), true, 512, JSON_THROW_ON_ERROR);
}

function store_path(string $name): string
{
    if (!is_dir(STORAGE_DIR)) {
        mkdir(STORAGE_DIR, 0775, true);
    }

    return STORAGE_DIR . '/' . preg_replace('/[^A-Za-z0-9_-]/', '', $name) . '.json';
}

function store_read(string $name): array
{
    $file = store_path($name);

    return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
}

function store_write(string $name, array $data): void
{
    file_put_contents(store_path($name), json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}

function user_id(array $body): string
{
    $userId = (string) ($body['user_id'] ?? '');
    foreach (load_data('users') as $user) {
        if ($user['user_id'] === $userId) {
            return $userId;
        }
    }
    fail('E404', '사용자를 찾을 수 없습니다.', 404);
}

function public_user(array $user): array
{
    unset($user['password']);

    return $user;
}

function products_by_id(): array
{
    $vendors = array_column(load_data('vendors'), 'name', 'vendor_id');
    $result  = [];
    foreach (load_data('products') as $p) {
        $p['vendor_name'] = $vendors[$p['vendor_id']] ?? '';
        $result[$p['product_id']] = $p;
    }

    return $result;
}

function qty_of(array $body): int
{
    $qty = filter_var($body['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => MAX_QTY]]);
    if ($qty === false) {
        fail('E422', '수량은 1~' . MAX_QTY . ' 사이여야 합니다.', 422);
    }

    return $qty;
}

/* ───────────── 인증 ───────────── */

function auth_login(array $body): never
{
    $loginId  = (string) ($body['login_id'] ?? '');
    $password = (string) ($body['password'] ?? '');

    foreach (load_data('users') as $user) {
        if ($user['login_id'] === $loginId && password_matches($user, $password)) {
            ok(public_user($user));
        }
    }
    fail('E401', '아이디 또는 비밀번호가 올바르지 않습니다.', 401);
}

/**
 * 비밀번호 확인
 *  - 변경한 비밀번호는 storage/passwords.json 에 password_hash 로만 저장한다.
 *  - 한 번도 바꾸지 않은 데모 계정만 data/users.json 의 초기값과 비교한다. (Mock 전용)
 */
function password_matches(array $user, string $password): bool
{
    $hash = store_read('passwords')[$user['user_id']] ?? null;

    return $hash !== null ? password_verify($password, $hash) : hash_equals($user['password'], $password);
}

function account_password(array $body): never
{
    $userId  = user_id($body);
    $current = (string) ($body['current_password'] ?? '');
    $next    = (string) ($body['new_password'] ?? '');
    $user    = array_column(load_data('users'), null, 'user_id')[$userId];

    // 현재 비밀번호를 계속 틀리면 잠시 잠근다 (로그인된 쿠키를 탈취한 사람의 비밀번호 추측 방지)
    $fails = store_read('password_fails');
    $state = $fails[$userId] ?? ['count' => 0, 'until' => 0];
    if ($state['until'] > time()) {
        fail('E429', '비밀번호를 여러 번 틀려 ' . ceil(($state['until'] - time()) / 60) . '분 후에 다시 시도할 수 있습니다.', 429);
    }

    if (!password_matches($user, $current)) {
        $state['count']++;
        if ($state['count'] >= PW_MAX_FAIL) {
            $state = ['count' => 0, 'until' => time() + PW_LOCK_SECS];
        }
        $fails[$userId] = $state;
        store_write('password_fails', $fails);
        fail('E401', '현재 비밀번호가 올바르지 않습니다.', 401);
    }
    if (hash_equals($current, $next)) {
        fail('E422', '새 비밀번호가 현재 비밀번호와 같습니다.', 422);
    }
    if (mb_strlen($next) < 8 || mb_strlen($next) > 64) {
        fail('E422', '비밀번호는 8~64자여야 합니다.', 422); // 정책 검증은 백엔드도 한 번 더 한다
    }

    unset($fails[$userId]);
    store_write('password_fails', $fails);

    $passwords          = store_read('passwords');
    $passwords[$userId] = password_hash($next, PASSWORD_DEFAULT);
    store_write('passwords', $passwords);

    ok(['changed_at' => date('Y-m-d H:i:s')]);
}

function auth_sso_user(array $body): never
{
    $userId = user_id($body);
    foreach (load_data('users') as $user) {
        if ($user['user_id'] === $userId) {
            ok(public_user($user));
        }
    }
    fail('E404', '사용자를 찾을 수 없습니다.', 404);
}

/* ───────────── 상품 ───────────── */

function products_search(array $body): never
{
    $userId   = user_id($body);
    $vendorId = (string) ($body['vendor_id'] ?? '');
    $keyword  = trim((string) ($body['keyword'] ?? ''));
    $sort     = (string) ($body['sort'] ?? 'default');
    $page     = max(1, (int) ($body['page'] ?? 1));
    $size     = max(1, min(100, (int) ($body['page_size'] ?? 12)));

    if ($keyword === 'error') {
        fail('E999', '(테스트) 상품 조회 중 백엔드 오류가 발생했습니다.', 500);
    }

    $basket = store_read("basket_{$userId}");
    $items  = array_values(array_filter(products_by_id(), static fn (array $p): bool =>
        ($vendorId === '' || $p['vendor_id'] === $vendorId)
        && ($keyword === '' || mb_stripos($p['name'], $keyword) !== false)
    ));

    usort($items, match ($sort) {
        'price_asc'  => static fn ($a, $b) => $a['unit_price'] <=> $b['unit_price'],
        'price_desc' => static fn ($a, $b) => $b['unit_price'] <=> $a['unit_price'],
        'name'       => static fn ($a, $b) => strcmp($a['name'], $b['name']),
        default      => static fn ($a, $b) => strcmp($a['product_id'], $b['product_id']),
    });

    $total     = count($items);
    $totalPage = max(1, (int) ceil($total / $size));
    $page      = min($page, $totalPage);
    $items     = array_slice($items, ($page - 1) * $size, $size);

    foreach ($items as &$item) {
        $item['basket_qty'] = (int) ($basket[$item['product_id']] ?? 0);
    }
    unset($item);

    ok(['items' => $items, 'total' => $total, 'page' => $page, 'total_page' => $totalPage]);
}

/* ───────────── 장바구니 ───────────── */

function basket_view(string $userId): array
{
    $products = products_by_id();
    $items    = [];
    $totalQty = 0;
    $totalAmt = 0;

    foreach (store_read("basket_{$userId}") as $productId => $qty) {
        $p = $products[$productId] ?? null;
        if ($p === null) {
            continue;
        }
        $amount    = $p['unit_price'] * $qty;
        $items[]   = [
            'product_id'  => $productId,
            'name'        => $p['name'],
            'vendor_name' => $p['vendor_name'],
            'unit_price'  => $p['unit_price'],
            'qty'         => $qty,
            'amount'      => $amount,
        ];
        $totalQty += $qty;
        $totalAmt += $amount;
    }

    return ['items' => $items, 'total_qty' => $totalQty, 'total_amount' => $totalAmt];
}

function basket_add(array $body): never
{
    $userId    = user_id($body);
    $productId = (string) ($body['product_id'] ?? '');
    $qty       = qty_of($body);
    $product   = products_by_id()[$productId] ?? fail('E404', '상품을 찾을 수 없습니다.', 404);

    if (!$product['in_stock']) {
        fail('E410', '품절된 상품입니다.', 409);
    }

    $basket = store_read("basket_{$userId}");
    $next   = (int) ($basket[$productId] ?? 0) + $qty;
    if ($next > MAX_QTY) {
        fail('E422', '한 상품은 최대 ' . number_format(MAX_QTY) . '개까지 담을 수 있습니다.', 422);
    }

    $basket[$productId] = $next;
    store_write("basket_{$userId}", $basket);
    ok(basket_view($userId));
}

function basket_update(array $body): never
{
    $userId    = user_id($body);
    $productId = (string) ($body['product_id'] ?? '');
    $qty       = qty_of($body);
    $basket    = store_read("basket_{$userId}");

    if (!isset($basket[$productId])) {
        fail('E404', '장바구니에 없는 상품입니다.', 404);
    }

    $basket[$productId] = $qty;
    store_write("basket_{$userId}", $basket);
    ok(basket_view($userId));
}

function basket_remove(array $body): never
{
    $userId = user_id($body);
    $basket = store_read("basket_{$userId}");
    unset($basket[(string) ($body['product_id'] ?? '')]);
    store_write("basket_{$userId}", $basket);
    ok(basket_view($userId));
}

/* ───────────── 발주서 (일괄 주문) ───────────── */

/**
 * 발주서 행 검증 — 행마다 결과를 돌려준다 (한 행이 틀려도 전체를 실패시키지 않음)
 * lines: [{ row, product_id, qty }]
 */
function ordersheet_check(string $userId, mixed $lines): array
{
    if (!is_array($lines) || $lines === [] || count($lines) > ORDERSHEET_MAX_LINES) {
        fail('E422', '발주서는 1~' . ORDERSHEET_MAX_LINES . '행까지 처리할 수 있습니다.', 422);
    }

    $products = products_by_id();
    $basket   = store_read("basket_{$userId}");
    $results  = [];

    foreach ($lines as $line) {
        $productId = (string) ($line['product_id'] ?? '');
        $qty       = filter_var($line['qty'] ?? null, FILTER_VALIDATE_INT);
        $p         = $products[$productId] ?? null;

        $error = match (true) {
            $p === null                                   => '존재하지 않는 상품코드',
            !$p['in_stock']                               => '품절 상품',
            $qty === false || $qty < 1 || $qty > MAX_QTY  => '수량은 1~' . MAX_QTY,
            default                                       => '',
        };

        $results[] = [
            'row'         => (int) ($line['row'] ?? 0),
            'product_id'  => $productId,
            'qty'         => $qty === false ? 0 : $qty,
            'ok'          => $error === '',
            'error'       => $error,
            'name'        => $p['name'] ?? '',
            'vendor_name' => $p['vendor_name'] ?? '',
            'unit_price'  => (int) ($p['unit_price'] ?? 0),
            'amount'      => $error === '' ? $p['unit_price'] * $qty : 0,
            'basket_qty'  => (int) ($basket[$productId] ?? 0),
        ];
    }

    return $results;
}

/**
 * 장바구니 일괄 담기 — 전부 성공하거나 전부 실패 (all-or-nothing)
 * mode: append(기존 장바구니에 더하기) | replace(장바구니를 발주서 내용으로 교체)
 */
function basket_bulk_add(array $body): never
{
    $userId = user_id($body);
    $mode   = (string) ($body['mode'] ?? 'append');
    if (!in_array($mode, ['append', 'replace'], true)) {
        fail('E422', '담기 방식이 올바르지 않습니다.', 422);
    }

    $results = ordersheet_check($userId, $body['lines'] ?? []);
    $bad     = array_filter($results, static fn ($r) => !$r['ok']);
    if ($bad !== []) {
        fail('E422', '담을 수 없는 상품이 ' . count($bad) . '건 있습니다. 발주서를 다시 확인해 주세요.', 422);
    }

    $basket = $mode === 'replace' ? [] : store_read("basket_{$userId}");
    foreach ($results as $r) {
        $basket[$r['product_id']] = (int) ($basket[$r['product_id']] ?? 0) + $r['qty'];
        if ($basket[$r['product_id']] > MAX_QTY) {
            fail('E422', "{$r['name']}: 장바구니 수량이 " . number_format(MAX_QTY) . '개를 넘습니다.', 422);
        }
    }

    store_write("basket_{$userId}", $basket); // 검증이 모두 끝난 뒤 한 번에 저장
    ok(basket_view($userId));
}

/* ───────────── 카드 / 결제 ───────────── */

/** 등록 카드 — 한 번이라도 등록·삭제했으면 storage, 아니면 초기 데이터 */
function cards_of(string $userId): array
{
    $file = store_path("cards_{$userId}");

    return is_file($file) ? store_read("cards_{$userId}") : (load_data('cards')[$userId] ?? []);
}

/** 화면으로 내려보낼 필드만 (내부 플래그 test_fail 등은 제외) */
function public_card(array $card): array
{
    return [
        'card_id'       => $card['card_id'],
        'card_name'     => $card['card_name'],
        'masked_no'     => $card['masked_no'],
        'expiry'        => $card['expiry'] ?? '',
        'registered_at' => $card['registered_at'] ?? '',
        'approval_limit' => card_limit($card),
    ];
}

/** 카드 1회 승인한도 (카드사가 정한 한 번에 승인할 수 있는 최대 금액) */
function card_limit(array $card): int
{
    return (int) ($card['approval_limit'] ?? CARD_DEFAULT_LIMIT);
}

function luhn_ok(string $digits): bool
{
    $sum = 0;
    foreach (array_reverse(str_split($digits)) as $i => $d) {
        $n = (int) $d * ($i % 2 === 1 ? 2 : 1);
        $sum += $n > 9 ? $n - 9 : $n;
    }

    return $sum % 10 === 0;
}

/**
 * 카드 등록
 *  실제 서비스라면 카드사/PG 에 카드 정보를 보내 인증하고 "빌링키"만 돌려받아 저장한다.
 *  Mock 도 같은 원칙으로 카드번호 원문·비밀번호·생년월일은 저장하지 않고 마스킹 번호만 남긴다.
 */
function cards_add(array $body): never
{
    $userId = user_id($body);
    $cardNo = (string) ($body['card_no'] ?? '');
    $expiry = (string) ($body['expiry'] ?? '');
    $name   = trim((string) ($body['card_name'] ?? ''));

    // BFF 가 검증했더라도 백엔드는 다시 검증한다 (BFF 를 거치지 않는 호출 대비)
    if (!preg_match('/^\d{15,16}$/', $cardNo) || !luhn_ok($cardNo)) {
        fail('E422', '카드번호가 올바르지 않습니다.', 422);
    }
    if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $expiry, $m) || sprintf('20%s%s', $m[2], $m[1]) < date('Ym')) {
        fail('E422', '유효기간이 지났거나 올바르지 않습니다.', 422);
    }
    if (!preg_match('/^\d{6}$|^\d{10}$/', (string) ($body['owner_id'] ?? '')) || !preg_match('/^\d{2}$/', (string) ($body['card_pw2'] ?? ''))) {
        fail('E422', '카드 소유자 확인 정보가 올바르지 않습니다.', 422);
    }
    if (str_starts_with($cardNo, '4000')) {
        fail('E402', '카드사 인증에 실패했습니다. (테스트: 4000 으로 시작하는 번호)', 402);
    }

    $cards  = cards_of($userId);
    $masked = substr($cardNo, 0, 4) . '-****-****-' . substr($cardNo, -4);
    if (count($cards) >= MAX_CARDS) {
        fail('E422', '카드는 최대 ' . MAX_CARDS . '장까지 등록할 수 있습니다.', 422);
    }
    if (in_array($masked, array_column($cards, 'masked_no'), true)) {
        fail('E409', '이미 등록된 카드입니다.', 409);
    }

    do {
        $cardId = 'C' . random_int(1000, 99999);
    } while (in_array($cardId, array_column($cards, 'card_id'), true));

    $cards[] = [
        'card_id'       => $cardId,
        'card_name'     => $name !== '' ? mb_substr($name, 0, 20) : '법인카드 ' . substr($cardNo, -4),
        'masked_no'     => $masked,
        'expiry'        => $expiry,
        'registered_at' => date('Y-m-d H:i:s'),
    ];
    store_write("cards_{$userId}", $cards);

    ok(array_map('public_card', $cards));
}

function cards_remove(array $body): never
{
    $userId = user_id($body);
    $cardId = (string) ($body['card_id'] ?? '');
    $cards  = cards_of($userId);
    $left   = array_values(array_filter($cards, static fn ($c) => $c['card_id'] !== $cardId));

    if (count($left) === count($cards)) {
        fail('E404', '등록되지 않은 카드입니다.', 404);
    }

    store_write("cards_{$userId}", $left);
    ok(array_map('public_card', $left));
}

/** 계정의 결제 계약 유형 — 백엔드 데이터 기준 (SPLIT: 일반+분할, CARD: 일반만) */
function pay_contract(string $userId): string
{
    foreach (load_data('users') as $user) {
        if ($user['user_id'] === $userId) {
            return ($user['pay_contract'] ?? '') === 'SPLIT' ? 'SPLIT' : 'CARD';
        }
    }

    return 'CARD';
}

function payments_options(array $body): never
{
    $contract = pay_contract(user_id($body));

    ok([
        'contract'         => $contract,
        'split_counts'     => $contract === 'SPLIT' ? SPLIT_COUNTS : [],
        'split_min_amount' => SPLIT_MIN_AMOUNT,
    ]);
}

/** 분할 금액 규칙 (BFF 의 SplitPayment 와 같은 규칙을 백엔드에서 독립적으로 확인) */
function split_error(int $total, mixed $splits): string
{
    if (!is_array($splits) || !array_is_list($splits) || !in_array(count($splits), SPLIT_COUNTS, true)) {
        return '분할 횟수가 올바르지 않습니다.';
    }
    foreach ($splits as $value) {
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < SPLIT_MIN_AMOUNT) {
            return sprintf('회차별 금액은 %s원 이상이어야 합니다.', number_format(SPLIT_MIN_AMOUNT));
        }
    }
    $amounts = array_map('intval', $splits);
    if (array_sum($amounts) !== $total) {
        return '분할 금액의 합계가 결제 금액과 다릅니다.';
    }
    if (count(array_unique($amounts)) !== count($amounts)) {
        return '회차별 금액은 서로 달라야 합니다.';
    }

    return '';
}

/**
 * 카드 승인 1건 (PG 승인 API 흉내)
 * @return array{0: bool, 1: string} [성공 여부, 승인번호 또는 실패 사유]
 */
function card_approve(array $card, int $amount, int $seq, bool $isSplit): array
{
    if (!empty($card['test_fail'])) {
        return [false, '카드 한도가 초과되었습니다. (테스트 카드)'];
    }
    if ($isSplit && (int) ($card['test_fail_on_seq'] ?? 0) === $seq) {
        return [false, "카드사 응답 오류입니다. (테스트: {$seq}회차 승인 실패 카드)"];
    }
    if ($amount > card_limit($card)) {
        return [false, sprintf('카드 1회 승인한도(%s원)를 초과했습니다.', number_format(card_limit($card)))];
    }

    return [true, 'AP' . date('ymdHis') . random_int(1000, 9999)];
}

/** 승인 취소 (보상 처리). 취소 이력은 storage/card_cancels.json 에서 확인할 수 있다 */
function card_cancel(string $userId, string $idempotencyKey, array $approval): void
{
    $cancels   = store_read('card_cancels');
    $cancels[] = [
        'user_id'         => $userId,
        'idempotency_key' => $idempotencyKey,
        'seq'             => $approval['seq'],
        'amount'          => $approval['amount'],
        'approval_no'     => $approval['approval_no'],
        'canceled_at'     => date('Y-m-d H:i:s'),
        'reason'          => '분할결제 후속 회차 승인 실패',
    ];
    store_write('card_cancels', $cancels);
}

function payments_basket(array $body): never
{
    $userId      = user_id($body);
    $cardId      = (string) ($body['card_id'] ?? '');
    $installment = (int) ($body['installment'] ?? 0);
    $amount      = (int) ($body['amount'] ?? 0);
    $key         = (string) ($body['idempotency_key'] ?? '');

    if ($key === '') {
        fail('E422', '멱등키가 없습니다.', 422);
    }

    // 같은 키로 다시 들어온 요청 → 새로 결제하지 않고 처음 결과를 그대로 돌려준다
    $payments = store_read('payments');
    if (isset($payments[$key])) {
        if ($payments[$key]['user_id'] !== $userId) {
            fail('E409', '잘못된 결제 요청입니다.', 409);
        }
        ok($payments[$key]['result']);
    }

    $card = null;
    foreach (cards_of($userId) as $c) {
        if ($c['card_id'] === $cardId) {
            $card = $c;
        }
    }
    if ($card === null) {
        fail('E404', '등록되지 않은 카드입니다.', 404);
    }

    $basket = basket_view($userId);
    if ($basket['items'] === []) {
        fail('E422', '장바구니가 비어 있습니다.', 422);
    }
    if ($basket['total_amount'] !== $amount) {
        fail('E409', '결제 금액이 장바구니 금액과 다릅니다.', 409);
    }

    // 결제 방식 검증 — BFF 가 검증했더라도 백엔드는 계약 유형과 분할 규칙을 다시 확인한다
    $mode   = (string) ($body['pay_mode'] ?? 'NORMAL');
    $splits = $body['splits'] ?? [];
    if (!in_array($mode, ['NORMAL', 'SPLIT'], true)) {
        fail('E422', '결제 방식이 올바르지 않습니다.', 422);
    }
    if ($mode === 'SPLIT') {
        if (pay_contract($userId) !== 'SPLIT') {
            fail('E403', '분할결제를 사용할 수 없는 계약입니다.', 403);
        }
        if ($installment !== 0) {
            fail('E422', '분할결제는 회차별 일시불로만 결제됩니다.', 422);
        }
        if (($error = split_error($amount, $splits)) !== '') {
            fail('E422', $error, 422);
        }
        $splits = array_map('intval', $splits);
    } else {
        $splits = [$amount]; // 일반결제 = 1회 승인
    }

    // 회차별 승인. 하나라도 실패하면 앞서 승인된 회차를 모두 취소한다 (일부만 결제된 주문을 남기지 않음)
    $approved = [];
    foreach ($splits as $i => $splitAmount) {
        $seq = $i + 1;
        [$okApproval, $value] = card_approve($card, $splitAmount, $seq, $mode === 'SPLIT');

        if (!$okApproval) {
            foreach ($approved as $a) {
                card_cancel($userId, $key, $a);
            }
            if ($mode === 'SPLIT') {
                $message = sprintf('%d회차 승인에 실패했습니다. %s', $seq, $value)
                    . ($approved !== [] ? sprintf(' 앞서 승인된 %d건은 모두 취소했습니다.', count($approved)) : '');
            } else {
                $message = $value . (pay_contract($userId) === 'SPLIT' && $amount > card_limit($card) ? ' 분할결제를 이용해 주세요.' : '');
            }
            fail('E402', $message, 402);
        }

        $approved[] = ['seq' => $seq, 'amount' => $splitAmount, 'approval_no' => $value];
    }

    $result = [
        'order_no'    => 'ORD' . date('YmdHis') . random_int(100, 999),
        'amount'      => $amount,
        'installment' => $installment,
        'pay_mode'    => $mode,
        'splits'      => $mode === 'SPLIT' ? $approved : [],
        'card_name'   => $card['card_name'],
        'paid_at'     => date('Y-m-d H:i:s'),
    ];

    $orders = orders_of($userId); // 샘플 주문이 아직 없으면 먼저 만들어 둔다

    $payments[$key] = ['user_id' => $userId, 'result' => $result, 'items' => $basket['items']];
    store_write('payments', $payments);
    store_write("basket_{$userId}", []);

    array_unshift($orders, order_from_payment($result, $basket['items']));
    store_write("orders_{$userId}", $orders);

    ok($result);
}

/* ───────────── 주문내역 ───────────── */

function order_from_payment(array $result, array $items): array
{
    return [
        'order_no'    => $result['order_no'],
        'ordered_at'  => $result['paid_at'],
        'status'      => 'PAID',
        'card_name'   => $result['card_name'],
        'installment' => $result['installment'],
        'pay_mode'    => $result['pay_mode'] ?? 'NORMAL',
        'splits'      => $result['splits'] ?? [],
        'amount'      => $result['amount'],
        'items'       => $items,
    ];
}

/** 사용자 주문 목록 (최신순). 처음 조회 시 샘플 주문 + 기존 결제 기록으로 만든다. */
function orders_of(string $userId): array
{
    if (is_file(store_path("orders_{$userId}"))) {
        return store_read("orders_{$userId}");
    }

    $orders = seed_orders($userId);
    foreach (store_read('payments') as $payment) {
        if ($payment['user_id'] === $userId) {
            $orders[] = order_from_payment($payment['result'], $payment['items']);
        }
    }

    usort($orders, static fn ($a, $b) => strcmp($b['ordered_at'], $a['ordered_at']));
    store_write("orders_{$userId}", $orders);

    return $orders;
}

/** 데모용 샘플 주문 — 사용자별로 항상 같은 구성이 나오도록 시드를 고정한다 */
function seed_orders(string $userId): array
{
    mt_srand(crc32($userId));

    $products = array_values(array_filter(products_by_id(), static fn ($p) => $p['in_stock']));
    $cards    = array_values(array_filter(cards_of($userId), static fn ($c) => empty($c['test_fail'])));
    $count    = $userId === 'U0001' ? 32 : 8;
    $orders   = [];

    for ($i = 0; $i < $count; $i++) {
        $ts     = strtotime(sprintf('-%d days %02d:%02d:%02d', mt_rand(1, 200), mt_rand(9, 18), mt_rand(0, 59), mt_rand(0, 59)));
        $items  = [];
        $picked = (array) array_rand($products, mt_rand(1, 4));
        foreach ($picked as $idx) {
            $p   = $products[$idx];
            $qty = [5, 10, 20, 30, 50, 100][mt_rand(0, 5)];
            $items[] = [
                'product_id'  => $p['product_id'],
                'name'        => $p['name'],
                'vendor_name' => $p['vendor_name'],
                'unit_price'  => $p['unit_price'],
                'qty'         => $qty,
                'amount'      => $p['unit_price'] * $qty,
            ];
        }
        $amount = array_sum(array_column($items, 'amount'));

        $orders[] = [
            'order_no'    => 'ORD' . date('YmdHis', $ts) . mt_rand(100, 999),
            'ordered_at'  => date('Y-m-d H:i:s', $ts),
            'status'      => mt_rand(1, 10) === 1 ? 'CANCELED' : 'PAID',
            'card_name'   => $cards[mt_rand(0, count($cards) - 1)]['card_name'],
            'installment' => $amount >= 50000 && mt_rand(1, 3) === 1 ? [2, 3, 6][mt_rand(0, 2)] : 0,
            'amount'      => $amount,
            'items'       => $items,
        ];
    }

    mt_srand();

    return $orders;
}

function date_of(array $body, string $key): string
{
    $value = (string) ($body[$key] ?? '');
    $date  = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($date === false || $date->format('Y-m-d') !== $value) {
        fail('E422', "{$key} 날짜 형식이 올바르지 않습니다. (YYYY-MM-DD)", 422);
    }

    return $value;
}

function orders_search(array $body): never
{
    $userId    = user_id($body);
    $from      = date_of($body, 'from');
    $to        = date_of($body, 'to');
    $status    = (string) ($body['status'] ?? '');
    $keyword   = trim((string) ($body['keyword'] ?? ''));
    $withItems = !empty($body['with_items']);
    $page      = max(1, (int) ($body['page'] ?? 1));
    $size      = max(1, min(500, (int) ($body['page_size'] ?? 10)));

    if ($from > $to) {
        fail('E422', '조회 시작일이 종료일보다 늦습니다.', 422);
    }
    if ($status !== '' && !in_array($status, ORDER_STATUSES, true)) {
        fail('E422', '주문 상태 값이 올바르지 않습니다.', 422);
    }

    $matched = array_values(array_filter(orders_of($userId), static function (array $o) use ($from, $to, $status, $keyword): bool {
        $day = substr($o['ordered_at'], 0, 10);
        if ($day < $from || $day > $to || ($status !== '' && $o['status'] !== $status)) {
            return false;
        }
        if ($keyword === '' || stripos($o['order_no'], $keyword) !== false) {
            return true;
        }
        foreach ($o['items'] as $item) {
            if (mb_stripos($item['name'], $keyword) !== false) {
                return true;
            }
        }

        return false;
    }));

    $paid      = array_filter($matched, static fn ($o) => $o['status'] === 'PAID');
    $total     = count($matched);
    $totalPage = max(1, (int) ceil($total / $size));
    $page      = min($page, $totalPage);

    $items = array_map(static function (array $o) use ($withItems): array {
        $row = [
            'order_no'        => $o['order_no'],
            'ordered_at'      => $o['ordered_at'],
            'status'          => $o['status'],
            'card_name'       => $o['card_name'],
            'installment'     => $o['installment'],
            'pay_mode'        => $o['pay_mode'] ?? 'NORMAL',
            'split_count'     => count($o['splits'] ?? []),
            'amount'          => $o['amount'],
            'item_count'      => count($o['items']),
            'total_qty'       => array_sum(array_column($o['items'], 'qty')),
            'first_item_name' => $o['items'][0]['name'] ?? '',
        ];
        if ($withItems) {
            $row['items'] = $o['items'];
        }

        return $row;
    }, array_slice($matched, ($page - 1) * $size, $size));

    ok([
        'items'      => $items,
        'total'      => $total,
        'page'       => $page,
        'total_page' => $totalPage,
        'summary'    => [
            'paid_count'  => count($paid),
            'paid_amount' => array_sum(array_column($paid, 'amount')),
        ],
    ]);
}

function orders_detail(array $body): never
{
    $userId  = user_id($body);
    $orderNo = (string) ($body['order_no'] ?? '');

    // 사용자 본인의 주문 안에서만 찾는다 → 다른 회사 주문번호를 넣어도 조회되지 않음
    foreach (orders_of($userId) as $order) {
        if ($order['order_no'] === $orderNo) {
            ok($order);
        }
    }
    fail('E404', '주문을 찾을 수 없습니다.', 404);
}

/* ───────────── 예금주 조회 (은행 실명조회 API 흉내) ───────────── */

function bank_holder(array $body): string
{
    $bank    = (string) ($body['bank_code'] ?? '');
    $account = preg_replace('/\D/', '', (string) ($body['account_no'] ?? ''));

    foreach (load_data('bank_accounts') as $a) {
        if ($a['bank_code'] === $bank && $a['account_no'] === $account) {
            return $a['holder'];
        }
    }
    fail('E404', '계좌를 찾을 수 없습니다. 은행과 계좌번호를 확인해 주세요.', 404);
}

/** 법인 표기·공백을 지운 비교용 이름: "(주) 한빛상사" == "주식회사 한빛상사" */
function norm_name(string $name): string
{
    return mb_strtolower(str_replace(['(주)', '㈜', '주식회사', '(유)', '유한회사', ' '], '', $name));
}

/* ───────────── 공급자 ───────────── */

/** 사업자등록번호 체크섬 */
function biz_no_ok(string $no): bool
{
    if (!preg_match('/^\d{10}$/', $no)) {
        return false;
    }
    $d   = array_map('intval', str_split($no));
    $sum = 0;
    foreach ([1, 3, 7, 1, 3, 7, 1, 3, 5] as $i => $w) {
        $sum += $d[$i] * $w;
    }
    $sum += intdiv($d[8] * 5, 10);

    return (10 - $sum % 10) % 10 === $d[9];
}

function file_path_of(string $userId, string $supplierId, string $fileId): string
{
    $dir = STORAGE_DIR . '/files';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    return $dir . '/' . preg_replace('/[^A-Za-z0-9_]/', '', "{$userId}_{$supplierId}_{$fileId}") . '.bin';
}

/** 사용자 공급자 목록. 처음 조회 시 샘플 데이터를 만든다. */
function suppliers_of(string $userId): array
{
    if (is_file(store_path("suppliers_{$userId}"))) {
        return store_read("suppliers_{$userId}");
    }

    // 승인 서류 샘플로 쓸 아주 작은 PDF
    $pdf  = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
          . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 120]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n"
          . "4 0 obj<</Length 44>>stream\nBT /F1 18 Tf 30 60 Td (SAMPLE DOCUMENT) Tj ET\nendstream endobj\n"
          . "5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    $file = static function (string $sid, string $fid, string $type, string $name) use ($userId, $pdf): array {
        file_put_contents(file_path_of($userId, $sid, $fid), $pdf);

        return ['file_id' => $fid, 'doc_type' => $type, 'original_name' => $name, 'mime' => 'application/pdf', 'size' => strlen($pdf), 'uploaded_at' => '2026-09-01 10:00:00'];
    };

    $base = ['contract_type' => 'DIRECT', 'reject_reason' => '', 'files' => [], 'updated_at' => '2026-09-01 10:00:00'];
    $seed = [
        'U0001' => [
            ['supplier_id' => 'S0001', 'name' => '주식회사 한빛상사', 'biz_no' => '1111111119', 'ceo_name' => '이한빛', 'bank_code' => '088', 'account_no' => '110123456789', 'account_holder' => '주식회사 한빛상사',
             'manager_name' => '박담당', 'manager_phone' => '010-1234-5678', 'manager_email' => 'sales@hanbit.example', 'status' => 'APPROVED', 'created_at' => '2026-08-20 14:10:00',
             'files' => [$file('S0001', 'F00001', 'BIZ_REG', '사업자등록증.pdf'), $file('S0001', 'F00002', 'BANKBOOK', '통장사본.pdf')]] + $base,
            ['supplier_id' => 'S0002', 'name' => '(주)누리유통', 'biz_no' => '2222222227', 'ceo_name' => '최누리', 'contract_type' => 'CONSIGN', 'bank_code' => '004', 'account_no' => '12345601234567', 'account_holder' => '(주)누리유통',
             'manager_name' => '정매니저', 'manager_phone' => '02-555-0101', 'manager_email' => 'biz@nuri.example', 'status' => 'PENDING', 'created_at' => '2026-11-28 09:30:00',
             'files' => [$file('S0002', 'F00003', 'BIZ_REG', '누리유통_사업자등록증.pdf')]] + $base,
            ['supplier_id' => 'S0003', 'name' => '다온페이 주식회사', 'biz_no' => '3333333336', 'ceo_name' => '한다온', 'bank_code' => '020', 'account_no' => '1002345678901', 'account_holder' => '다온페이 주식회사',
             'manager_name' => '윤과장', 'manager_phone' => '031-777-8888', 'manager_email' => 'pay@daon.example', 'status' => 'REJECTED', 'created_at' => '2026-11-15 16:45:00',
             'reject_reason' => '통장사본이 첨부되지 않았습니다. 통장사본을 첨부한 뒤 다시 신청해 주세요.'] + $base,
        ],
        'U0002' => [
            ['supplier_id' => 'S0001', 'name' => '김대표상점', 'biz_no' => '4444444444', 'ceo_name' => '김대표', 'bank_code' => '081', 'account_no' => '35791011121314', 'account_holder' => '김대표',
             'manager_name' => '김대표', 'manager_phone' => '010-9999-0000', 'manager_email' => 'kim@shop.example', 'status' => 'APPROVED', 'created_at' => '2026-07-01 11:00:00'] + $base,
        ],
    ][$userId] ?? [];

    store_write("suppliers_{$userId}", $seed);

    return $seed;
}

/** 로그인 사용자의 공급자 안에서만 찾는다 → [공급자, 전체 목록, 인덱스] */
function supplier_find(array $body): array
{
    $userId    = user_id($body);
    $id        = (string) ($body['supplier_id'] ?? '');
    $suppliers = suppliers_of($userId);

    foreach ($suppliers as $i => $s) {
        if ($s['supplier_id'] === $id) {
            return [$s, $suppliers, $i, $userId];
        }
    }
    fail('E404', '공급자를 찾을 수 없습니다.', 404);
}

function supplier_public(array $s): array
{
    $s['file_count'] = count($s['files']);
    $s['missing_docs'] = array_values(array_diff(REQUIRED_DOCS, array_column($s['files'], 'doc_type')));

    return $s;
}

function supplier_editable(array $s): void
{
    if ($s['status'] === 'APPROVED') {
        fail('E409', '승인된 공급자는 수정할 수 없습니다. 변경이 필요하면 관리자에게 요청해 주세요.', 409);
    }
}

function suppliers_search(array $body): never
{
    $userId  = user_id($body);
    $status  = (string) ($body['status'] ?? '');
    $keyword = norm_name(trim((string) ($body['keyword'] ?? '')));
    $page    = max(1, (int) ($body['page'] ?? 1));
    $size    = max(1, min(100, (int) ($body['page_size'] ?? 10)));

    $all    = suppliers_of($userId);
    $counts = array_fill_keys(SUPPLIER_STATUSES, 0);
    foreach ($all as $s) {
        $counts[$s['status']]++;
    }

    $matched = array_values(array_filter($all, static fn ($s) =>
        ($status === '' || $s['status'] === $status)
        && ($keyword === '' || str_contains(norm_name($s['name']), $keyword) || str_contains($s['biz_no'], $keyword))
    ));
    usort($matched, static fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));

    $total     = count($matched);
    $totalPage = max(1, (int) ceil($total / $size));
    $page      = min($page, $totalPage);
    $items     = array_map(static function ($s) {
        $p = supplier_public($s);
        unset($p['files'], $p['account_no']); // 목록에는 계좌번호·파일 정보를 내려보내지 않는다

        return $p;
    }, array_slice($matched, ($page - 1) * $size, $size));

    ok(['items' => $items, 'total' => $total, 'page' => $page, 'total_page' => $totalPage, 'counts' => $counts]);
}

function suppliers_save(array $body): never
{
    $userId = user_id($body);
    $id     = (string) ($body['supplier_id'] ?? '');
    $now    = date('Y-m-d H:i:s');

    $fields = [];
    foreach (['name', 'biz_no', 'ceo_name', 'contract_type', 'bank_code', 'account_no', 'manager_name', 'manager_phone', 'manager_email'] as $k) {
        $fields[$k] = trim((string) ($body[$k] ?? ''));
    }
    $fields['biz_no']     = preg_replace('/\D/', '', $fields['biz_no']);
    $fields['account_no'] = preg_replace('/\D/', '', $fields['account_no']);

    // 백엔드도 핵심 규칙은 다시 검증한다
    if ($fields['name'] === '' || $fields['ceo_name'] === '' || !biz_no_ok($fields['biz_no'])) {
        fail('E422', '공급자 정보가 올바르지 않습니다.', 422);
    }
    if (!in_array($fields['contract_type'], ['DIRECT', 'CONSIGN'], true)) {
        fail('E422', '계약구분이 올바르지 않습니다.', 422);
    }

    // 클라이언트가 보낸 예금주명은 믿지 않고, 계좌로 다시 조회해서 공급자명/대표자명과 대조한다
    $holder = bank_holder($fields);
    if (!in_array(norm_name($holder), [norm_name($fields['name']), norm_name($fields['ceo_name'])], true)) {
        fail('E422', "예금주({$holder})가 공급자명 또는 대표자명과 다릅니다.", 422);
    }
    $fields['account_holder'] = $holder;

    $suppliers = suppliers_of($userId);
    foreach ($suppliers as $s) {
        if ($s['biz_no'] === $fields['biz_no'] && $s['supplier_id'] !== $id) {
            fail('E409', '이미 등록된 사업자등록번호입니다.', 409);
        }
    }

    if ($id === '') {
        $max = max([0, ...array_map(static fn ($s) => (int) substr($s['supplier_id'], 1), $suppliers)]);
        $new = $fields + [
            'supplier_id'   => sprintf('S%04d', $max + 1),
            'status'        => 'PENDING',
            'reject_reason' => '',
            'files'         => [],
            'created_at'    => $now,
            'updated_at'    => $now,
        ];
        $suppliers[] = $new;
        store_write("suppliers_{$userId}", $suppliers);
        ok(supplier_public($new));
    }

    [$s, , $i] = supplier_find($body);
    supplier_editable($s);

    // 반려된 건을 고치면 다시 승인대기로
    $suppliers[$i] = array_merge($s, $fields, ['status' => 'PENDING', 'reject_reason' => '', 'updated_at' => $now]);
    store_write("suppliers_{$userId}", $suppliers);
    ok(supplier_public($suppliers[$i]));
}

function suppliers_remove(array $body): never
{
    [$s, $suppliers, $i, $userId] = supplier_find($body);
    supplier_editable($s);

    foreach ($s['files'] as $f) {
        @unlink(file_path_of($userId, $s['supplier_id'], $f['file_id']));
    }
    array_splice($suppliers, $i, 1);
    store_write("suppliers_{$userId}", $suppliers);
    ok();
}

/** 승인/반려 — 실제로는 관리자 시스템의 기능. 데모에서는 개발 환경 버튼으로 호출한다. */
function suppliers_review(array $body): never
{
    [$s, $suppliers, $i, $userId] = supplier_find($body);
    $decision = (string) ($body['decision'] ?? '');
    $reason   = trim((string) ($body['reason'] ?? ''));

    if ($s['status'] !== 'PENDING') {
        fail('E409', '승인대기 상태에서만 처리할 수 있습니다.', 409);
    }
    if ($decision === 'APPROVE') {
        $missing = supplier_public($s)['missing_docs'];
        if ($missing !== []) {
            fail('E422', '필수 서류가 없어 승인할 수 없습니다.', 422);
        }
        $s['status'] = 'APPROVED';
    } elseif ($decision === 'REJECT' && $reason !== '') {
        $s['status']        = 'REJECTED';
        $s['reject_reason'] = mb_substr($reason, 0, 200);
    } else {
        fail('E422', '처리 구분 또는 반려 사유가 올바르지 않습니다.', 422);
    }

    $s['updated_at'] = date('Y-m-d H:i:s');
    $suppliers[$i]   = $s;
    store_write("suppliers_{$userId}", $suppliers);
    ok(supplier_public($s));
}

/* ───────────── 공급자 첨부파일 ───────────── */

function supplier_files_add(array $body): never
{
    [$s, $suppliers, $i, $userId] = supplier_find($body);
    supplier_editable($s);

    $docType = (string) ($body['doc_type'] ?? '');
    $mime    = (string) ($body['mime'] ?? '');
    $name    = (string) ($body['original_name'] ?? '');
    $content = base64_decode((string) ($body['content_base64'] ?? ''), true);

    if (!in_array($docType, DOC_TYPES, true) || !in_array($mime, FILE_MIMES, true) || $name === '' || $content === false || $content === '') {
        fail('E422', '첨부파일 정보가 올바르지 않습니다.', 422);
    }
    if (strlen($content) > FILE_MAX_BYTES) {
        fail('E413', '파일이 너무 큽니다.', 413);
    }
    if (count($s['files']) >= FILE_MAX_COUNT) {
        fail('E422', '첨부파일은 최대 ' . FILE_MAX_COUNT . '개까지 등록할 수 있습니다.', 422);
    }

    $fileId = 'F' . bin2hex(random_bytes(6));
    file_put_contents(file_path_of($userId, $s['supplier_id'], $fileId), $content, LOCK_EX);

    $s['files'][] = [
        'file_id'       => $fileId,
        'doc_type'      => $docType,
        'original_name' => mb_substr($name, 0, 100),
        'mime'          => $mime,
        'size'          => strlen($content),
        'uploaded_at'   => date('Y-m-d H:i:s'),
    ];
    $suppliers[$i] = $s;
    store_write("suppliers_{$userId}", $suppliers);
    ok(supplier_public($s));
}

function supplier_file_meta(array $s, string $fileId): array
{
    foreach ($s['files'] as $f) {
        if ($f['file_id'] === $fileId) {
            return $f;
        }
    }
    fail('E404', '파일을 찾을 수 없습니다.', 404);
}

function supplier_files_get(array $body): never
{
    [$s, , , $userId] = supplier_find($body);
    $meta = supplier_file_meta($s, (string) ($body['file_id'] ?? ''));
    $path = file_path_of($userId, $s['supplier_id'], $meta['file_id']);

    if (!is_file($path)) {
        fail('E404', '파일을 찾을 수 없습니다.', 404);
    }
    ok($meta + ['content_base64' => base64_encode((string) file_get_contents($path))]);
}

function supplier_files_remove(array $body): never
{
    [$s, $suppliers, $i, $userId] = supplier_find($body);
    supplier_editable($s);
    $meta = supplier_file_meta($s, (string) ($body['file_id'] ?? ''));

    @unlink(file_path_of($userId, $s['supplier_id'], $meta['file_id']));
    $s['files']    = array_values(array_filter($s['files'], static fn ($f) => $f['file_id'] !== $meta['file_id']));
    $suppliers[$i] = $s;
    store_write("suppliers_{$userId}", $suppliers);
    ok(supplier_public($s));
}

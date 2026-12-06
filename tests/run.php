<?php
declare(strict_types=1);

/**
 * 프레임워크 없는 최소 테스트 러너
 *   php tests/run.php
 * 보안과 직결되는 Crypto / 로그 마스킹 / 입력 정규화를 검증한다.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/../bootstrap.php';

$passed = 0;
$failed = 0;

function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  \u{2713} {$name}" . PHP_EOL;
    } catch (Throwable $e) {
        $failed++;
        echo "  \u{2717} {$name}: {$e->getMessage()}" . PHP_EOL;
    }
}

function assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message ?: sprintf('expected %s, got %s', var_export($expected, true), var_export($actual, true)));
    }
}

$enc = random_bytes(32);
$mac = random_bytes(32);

echo 'Crypto' . PHP_EOL;

test('암호화 후 복호화하면 원문이 나온다', function () use ($enc, $mac) {
    $token = Crypto::seal('{"user_id":"U0001"}', $enc, $mac);
    assert_same('{"user_id":"U0001"}', Crypto::open($token, $enc, $mac));
});

test('같은 원문이라도 매번 다른 토큰이 나온다 (랜덤 IV)', function () use ($enc, $mac) {
    assert_same(false, Crypto::seal('same', $enc, $mac) === Crypto::seal('same', $enc, $mac));
});

test('토큰을 1바이트라도 바꾸면 거부된다', function () use ($enc, $mac) {
    $token = Crypto::seal('hello', $enc, $mac);
    $tampered = substr($token, 0, 10) . ($token[10] === 'A' ? 'B' : 'A') . substr($token, 11);
    assert_same(null, Crypto::open($tampered, $enc, $mac));
});

test('다른 서명 키로는 열 수 없다', function () use ($enc, $mac) {
    $token = Crypto::seal('hello', $enc, $mac);
    assert_same(null, Crypto::open($token, $enc, random_bytes(32)));
});

test('형식이 깨진 입력은 null', function () use ($enc, $mac) {
    assert_same(null, Crypto::open('', $enc, $mac));
    assert_same(null, Crypto::open('not a token!!', $enc, $mac));
    assert_same(null, Crypto::open('abc', $enc, $mac));
});

echo PHP_EOL . 'Logger' . PHP_EOL;

test('민감 필드는 중첩 배열까지 마스킹된다', function () {
    $masked = Logger::mask([
        'login_id' => 'demo',
        'password' => 'secret',
        'payment'  => ['card_no' => '1111222233334444', 'CVC' => '123', 'amount' => 1000],
    ]);
    assert_same('demo', $masked['login_id']);
    assert_same('****', $masked['password']);
    assert_same('****', $masked['payment']['card_no']);
    assert_same('****', $masked['payment']['CVC']);
    assert_same(1000, $masked['payment']['amount']);
});

test('비밀번호 변경·카드 등록 요청의 민감 필드도 마스킹된다', function () {
    $masked = Logger::mask(['current_password' => 'a', 'new_password' => 'b', 'card_pw2' => '12', 'owner_id' => '900101', 'card_name' => '법인']);
    assert_same(['****', '****', '****', '****', '법인'], array_values($masked));
});

echo PHP_EOL . 'ProductApi::filters' . PHP_EOL;

test('허용되지 않은 값은 기본값으로 정리된다', function () {
    $f = ProductApi::filters(['vendor_id' => "V01'; DROP", 'sort' => 'evil', 'page' => '-3', 'keyword' => str_repeat('가', 80)]);
    assert_same('', $f['vendor_id']);
    assert_same('default', $f['sort']);
    assert_same(1, $f['page']);
    assert_same(50, mb_strlen($f['keyword']));
});

echo PHP_EOL . 'OrderApi::filters' . PHP_EOL;

$today = new DateTimeImmutable('2026-12-03');

test('날짜가 없거나 잘못되면 최근 1개월', function () use ($today) {
    $f = OrderApi::filters(['from' => '2026-02-31', 'to' => 'abc', 'status' => 'HACK'], $today);
    assert_same('2026-11-03', $f['from']);
    assert_same('2026-12-03', $f['to']);
    assert_same('', $f['status']);
});

test('시작일 > 종료일이면 서로 바꾸고, 미래 종료일은 오늘로', function () use ($today) {
    $f = OrderApi::filters(['from' => '2026-11-20', 'to' => '2026-10-01'], $today);
    assert_same(['2026-10-01', '2026-11-20'], [$f['from'], $f['to']]);
    assert_same('2026-12-03', OrderApi::filters(['from' => '2026-12-01', 'to' => '2027-01-01'], $today)['to']);
});

test('최대 조회 기간(1년)을 넘으면 시작일을 당기고 안내한다', function () use ($today) {
    $f = OrderApi::filters(['from' => '2020-01-01', 'to' => '2026-12-03'], $today);
    assert_same('2025-12-03', $f['from']);
    assert_same(true, $f['notice'] !== '');
});

test('주문번호 형식 검사', function () {
    assert_same(true, OrderApi::isOrderNo('ORD20261202025213920'));
    assert_same(false, OrderApi::isOrderNo('ORD2026'));
    assert_same(false, OrderApi::isOrderNo("ORD20261202025213920' OR 1=1"));
});

echo PHP_EOL . 'AccountApi::passwordPolicyError' . PHP_EOL;

test('비밀번호 정책', function () {
    $err = static fn (string $pw, string $cur = '') => AccountApi::passwordPolicyError($pw, 'demo', $cur) !== '';
    assert_same(true, $err('short1!'), '8자 미만');
    assert_same(true, $err('abcdefgh'), '1종류');
    assert_same(true, $err('abcde123'), '2종류인데 10자 미만');
    assert_same(false, $err('abcde12345'), '2종류 10자');
    assert_same(false, $err('abc12!@#'), '3종류 8자');
    assert_same(true, $err('aaaa1234!@'), '같은 문자 4연속');
    assert_same(true, $err('Demo1234!@'), '아이디 포함(대소문자 무시)');
    assert_same(true, $err('abc12!@#', 'abc12!@#'), '현재 비밀번호와 동일');
    assert_same(true, $err('abc 12!@#'), '공백');
});

echo PHP_EOL . 'CardApi::validate' . PHP_EOL;

$today = new DateTimeImmutable('2026-12-03');

test('정상 카드는 공백·하이픈을 지우고 형식을 맞춘다', function () use ($today) {
    [$card, $error] = CardApi::validate(['card_no' => '4111 1111-1111 1111', 'expiry' => '0128', 'owner_id' => '900101', 'card_pw2' => '12'], $today);
    assert_same('', $error);
    assert_same('4111111111111111', $card['card_no']);
    assert_same('01/28', $card['expiry']);
});

test('잘못된 카드 입력은 거부된다', function () use ($today) {
    $base = ['card_no' => '4111111111111111', 'expiry' => '12/26', 'owner_id' => '900101', 'card_pw2' => '12'];
    assert_same('', CardApi::validate($base, $today)[1], '이번 달 만료는 허용');
    assert_same(true, CardApi::validate(['card_no' => '4111111111111112'] + $base, $today)[1] !== '', 'Luhn 실패');
    assert_same(true, CardApi::validate(['expiry' => '11/26'] + $base, $today)[1] !== '', '만료');
    assert_same(true, CardApi::validate(['expiry' => '13/27'] + $base, $today)[1] !== '', '13월');
    assert_same(true, CardApi::validate(['owner_id' => '1234'] + $base, $today)[1] !== '', '소유자 정보');
    assert_same(true, CardApi::validate(['card_pw2' => 'ab'] + $base, $today)[1] !== '', '비밀번호 2자리');
});

echo PHP_EOL . 'csv_safe' . PHP_EOL;

test('수식으로 시작하는 문자열은 무력화, 숫자는 그대로', function () {
    assert_same("'=HYPERLINK(\"http://x\")", csv_safe('=HYPERLINK("http://x")'));
    assert_same("'+1+2", csv_safe('+1+2'));
    assert_same("'@SUM(A1)", csv_safe('@SUM(A1)'));
    assert_same('데모상사', csv_safe('데모상사'));
    assert_same(-5000, csv_safe(-5000));
});

echo PHP_EOL . 'SupplierApi' . PHP_EOL;

test('사업자등록번호 검증번호', function () {
    assert_same(true, SupplierApi::isBizNo('1111111119'));
    assert_same(false, SupplierApi::isBizNo('1111111111'), '반복 숫자라도 검증번호가 맞아야 통과');
    assert_same(false, SupplierApi::isBizNo('1234567890'), '마지막 자리 불일치');
    assert_same(false, SupplierApi::isBizNo('111-11-11119'), '하이픈은 validate 에서 제거한 뒤 검사');
});

test('예금주 비교는 법인 표기·공백 차이를 무시한다', function () {
    assert_same(true, SupplierApi::holderMatches('주식회사 한빛상사', '(주)한빛상사', '이한빛'));
    assert_same(true, SupplierApi::holderMatches('김대표', '김대표상점', '김 대표'), '개인사업자: 대표자명과 일치');
    assert_same(false, SupplierApi::holderMatches('홍길동', '(주)한빛상사', '이한빛'));
    assert_same(false, SupplierApi::holderMatches('', '', ''));
});

test('폼 검증은 필드별 오류를 돌려준다', function () {
    [$v, $errors] = SupplierApi::validate([
        'name' => '한빛상사', 'biz_no' => '111-11-11119', 'ceo_name' => '이한빛', 'contract_type' => 'DIRECT',
        'bank_code' => '088', 'account_no' => '110-123-456789', 'manager_name' => '박담당',
        'manager_phone' => '010-1234-5678', 'manager_email' => 'a@b.example',
    ]);
    assert_same([], $errors);
    assert_same('1111111119', $v['biz_no']);
    assert_same('110123456789', $v['account_no']);

    [, $errors] = SupplierApi::validate(['biz_no' => '1234567890', 'contract_type' => 'X', 'bank_code' => '999', 'manager_email' => 'nope']);
    foreach (['name', 'biz_no', 'ceo_name', 'contract_type', 'bank_code', 'account_no', 'manager_name', 'manager_phone', 'manager_email'] as $k) {
        assert_same(true, isset($errors[$k]), "{$k} 오류 누락");
    }
});

echo PHP_EOL . 'Upload::validate' . PHP_EOL;

$tmpDir = sys_get_temp_dir() . '/upload-test-' . bin2hex(random_bytes(4));
mkdir($tmpDir);
$make = static function (string $name, string $content) use ($tmpDir): array {
    $path = $tmpDir . '/' . bin2hex(random_bytes(4));
    file_put_contents($path, $content);

    return ['name' => $name, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];
};
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

test('정상 PNG·PDF 는 통과', function () use ($make, $png, $pdf) {
    [$file, $error] = Upload::validate($make('통장사본.png', $png), false);
    assert_same('', $error);
    assert_same('image/png', $file['mime']);
    assert_same('application/pdf', Upload::validate($make('사업자등록증.PDF', $pdf), false)[0]['mime']);
});

test('확장자만 바꾼 파일·허용 안 된 확장자·빈 파일은 거부', function () use ($make, $png) {
    assert_same(true, Upload::validate($make('shell.jpg', '<?php system($_GET["c"]);'), false)[0] === null, 'PHP 를 jpg 로 위장');
    assert_same(true, Upload::validate($make('doc.pdf', '<html><script>alert(1)</script></html>'), false)[0] === null, 'HTML 을 pdf 로 위장');
    assert_same(true, Upload::validate($make('image.jpg', $png), false)[0] === null, 'PNG 내용인데 jpg 확장자');
    assert_same(true, Upload::validate($make('run.exe', $png), false)[0] === null, '허용 안 된 확장자');
    assert_same(true, Upload::validate($make('empty.pdf', ''), false)[0] === null, '빈 파일');
    assert_same(true, Upload::validate(['error' => UPLOAD_ERR_INI_SIZE], false)[0] === null, 'php.ini 크기 초과');
    assert_same(true, Upload::validate(['error' => UPLOAD_ERR_NO_FILE], false)[0] === null, '파일 없음');
});

test('크기 제한을 넘으면 거부', function () use ($make, $pdf) {
    $big = $pdf . str_repeat('0', Upload::maxBytes());
    assert_same(true, Upload::validate($make('big.pdf', $big), false)[0] === null);
});

test('strict 모드에서는 업로드되지 않은 임의 경로를 거부 (is_uploaded_file)', function () use ($make, $pdf) {
    assert_same(true, Upload::validate($make('a.pdf', $pdf))[0] === null);
});

test('파일명 정리: 경로·제어문자·위험 문자 제거', function () {
    assert_same('passwd', Upload::cleanName('../../etc/passwd'));
    assert_same('evil.pdf', Upload::cleanName("..\\..\\evil.pdf"));
    assert_same('ab.pdf', Upload::cleanName("a\x00<b>.pdf"));
    assert_same('file', Upload::cleanName('...'));
    assert_same(true, mb_strlen(Upload::cleanName(str_repeat('가', 300) . '.pdf')) <= 100);
});

echo PHP_EOL . 'OrderSheet' . PHP_EOL;

/** 테스트용 xlsx 만들기 (공유 문자열 + 인라인 문자열 + 숫자 셀) */
$makeXlsx = static function (array $rows, int $extraEntries = 0): string {
    $tmp = tempnam(sys_get_temp_dir(), 'xt');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $shared = [];
    $xmlRows = '';
    foreach ($rows as $r => $cells) {
        $xmlRows .= '<row r="' . ($r + 1) . '">';
        foreach ($cells as $c => $v) {
            $ref = chr(65 + $c) . ($r + 1);
            if (is_int($v)) {
                $xmlRows .= "<c r=\"{$ref}\"><v>{$v}</v></c>";
            } elseif ($c % 2 === 0) {
                $shared[] = $v;
                $xmlRows .= "<c r=\"{$ref}\" t=\"s\"><v>" . (count($shared) - 1) . '</v></c>';
            } else {
                $xmlRows .= "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>" . htmlspecialchars($v) . '</t></is></c>';
            }
        }
        $xmlRows .= '</row>';
    }
    $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
    $zip->addFromString('xl/workbook.xml', "<workbook {$ns}><sheets><sheet name=\"발주\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/sharedStrings.xml', "<sst {$ns}>" . implode('', array_map(static fn ($s) => '<si><t>' . htmlspecialchars($s) . '</t></si>', $shared)) . '</sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet {$ns}><sheetData>{$xmlRows}</sheetData></worksheet>");
    for ($i = 0; $i < $extraEntries; $i++) {
        $zip->addFromString("junk/{$i}.txt", 'x');
    }
    $zip->close();
    $bytes = (string) file_get_contents($tmp);
    unlink($tmp);

    return $bytes;
};

test('엑셀 CP949 CSV: 인코딩 변환, 머리글 위치·열 순서 자유, 빈 수량 행은 건너뜀', function () {
    $csv = mb_convert_encoding("발주서 2026-12\n공급처,수량,상품명,상품코드\n한빛,\"1,000\",상품권,p001\n다온,,카드,P009\n누리,3,커피,P012\n", 'CP949', 'UTF-8');
    [$lines, $error] = OrderSheet::parse(['ext' => 'csv', 'bytes' => $csv]);
    assert_same('', $error);
    assert_same(2, count($lines));
    assert_same(['row' => 3, 'product_id' => 'P001', 'qty' => 1000], array_intersect_key($lines[0], array_flip(['row', 'product_id', 'qty'])));
    assert_same(5, $lines[1]['row'], '시트의 실제 행 번호를 유지');
});

test('UTF-8 BOM CSV 와 행별 형식 오류', function () {
    $csv = "\xEF\xBB\xBF상품코드,수량\nP001,2\n,5\nABC,1\nP002,두개\nP003,0\nP004,2.0\nP001,3\n";
    [$lines] = OrderSheet::parse(['ext' => 'csv', 'bytes' => $csv]);
    $errors = array_column($lines, 'error', 'row');
    assert_same('', $errors[2]);
    assert_same(true, $errors[3] !== '', '코드 없음');
    assert_same(true, $errors[4] !== '', '코드 형식');
    assert_same(true, $errors[5] !== '', '숫자 아님');
    assert_same(true, $errors[6] !== '', '0개');
    assert_same('', $errors[7], '"2.0" 은 2 로 인정');
    assert_same(['P001' => [2, 8]], OrderSheet::duplicates($lines));
});

test('머리글이 없거나 수량이 하나도 없으면 안내', function () {
    assert_same(true, OrderSheet::parse(['ext' => 'csv', 'bytes' => "a,b\n1,2\n"])[1] !== '');
    assert_same(true, OrderSheet::parse(['ext' => 'csv', 'bytes' => "상품코드,수량\nP001,\n"])[1] !== '');
    $many = "상품코드,수량\n" . str_repeat("P001,1\n", OrderSheet::MAX_LINES + 1);
    assert_same(true, OrderSheet::parse(['ext' => 'csv', 'bytes' => $many])[1] !== '', '행 수 초과');
});

test('XLSX: 공유 문자열·인라인 문자열·숫자 셀을 읽는다', function () use ($makeXlsx) {
    $bytes = $makeXlsx([['상품코드', '상품명', '수량'], ['P001', '상품권', 10], ['P005', '커피', ''], ['P007', '카드', 25]]);
    [$lines, $error] = OrderSheet::parse(['ext' => 'xlsx', 'bytes' => $bytes]);
    assert_same('', $error);
    assert_same([['P001', 10], ['P007', 25]], array_map(static fn ($l) => [$l['product_id'], $l['qty']], $lines));
});

test('XLSX: 깨진 파일·항목이 비정상적으로 많은 zip 은 거부', function () use ($makeXlsx) {
    assert_same(true, OrderSheet::parse(['ext' => 'xlsx', 'bytes' => 'PK not a zip'])[1] !== '');
    assert_same(true, OrderSheet::parse(['ext' => 'xlsx', 'bytes' => $makeXlsx([['상품코드', '수량']], 250)])[1] !== '');
});

test('발주서 업로드 형식 검사: CSV(CP949 포함)·XLSX 허용, 위장 파일 거부', function () use ($make, $makeXlsx, $png) {
    $cp949 = mb_convert_encoding("상품코드,수량\nP001,1\n", 'CP949', 'UTF-8');
    assert_same('', Upload::validate($make('발주.csv', $cp949), false, Upload::SHEET_TYPES)[1]);
    assert_same('', Upload::validate($make('발주.xlsx', $makeXlsx([['상품코드', '수량']])), false, Upload::SHEET_TYPES)[1]);
    assert_same(true, Upload::validate($make('발주.xlsx', $png), false, Upload::SHEET_TYPES)[0] === null, 'PNG 를 xlsx 로 위장');
    assert_same(true, Upload::validate($make('발주.xls', 'abc'), false, Upload::SHEET_TYPES)[0] === null, '구형 xls 미지원');
});

array_map('unlink', glob($tmpDir . '/*'));
rmdir($tmpDir);

echo PHP_EOL . 'SplitPayment' . PHP_EOL;

test('마지막 회차는 남은 금액으로 계산된다', function () {
    assert_same([120000, 100000, 80000], SplitPayment::withRemainder(300000, [120000, 100000]));
    assert_same([200000, -50000], SplitPayment::withRemainder(150000, ['200000']), '초과 입력은 음수 잔액 → validate 에서 거부');
});

test('정상 분할 (2회·3회)', function () {
    assert_same('', SplitPayment::validate(300000, [120000, 100000, 80000]));
    assert_same('', SplitPayment::validate(50000, [30000, 20000]));
});

test('분할 횟수·형식이 맞지 않으면 거부', function () {
    assert_same(false, SplitPayment::validate(300000, [300000]) === '', '1회');
    assert_same(false, SplitPayment::validate(300000, [60000, 70000, 80000, 90000]) === '', '4회');
    assert_same(false, SplitPayment::validate(300000, ['a' => 150000, 'b' => 150001]) === '', '연관 배열');
    assert_same(false, SplitPayment::validate(300000, '150000,150000') === '', '문자열');
    assert_same(false, SplitPayment::validate(300000, [150000.5, 149999.5]) === '', '소수');
});

test('합계 불일치·최소 금액 미만·잔액 0 이하는 거부', function () {
    assert_same('분할 금액의 합계가 결제 금액과 다릅니다.', SplitPayment::validate(300000, [100000, 100001, 99998]));
    assert_same(true, str_contains(SplitPayment::validate(300000, [295000, 5000]), '2회차'), '최소 금액 미만 회차를 알려준다');
    assert_same(false, SplitPayment::validate(300000, SplitPayment::withRemainder(300000, [300000])) === '', '잔액 0');
    assert_same(false, SplitPayment::validate(15000, [10000, 5000]) === '', '분할 가능 최소 결제금액 미만');
});

test('회차별 금액이 같으면 거부 (중복 승인 오인 방지)', function () {
    assert_same('회차별 금액은 서로 달라야 합니다.', SplitPayment::validate(300000, [100000, 100000, 100000]));
    assert_same('회차별 금액은 서로 달라야 합니다.', SplitPayment::validate(200000, [100000, 100000]));
});

echo PHP_EOL . "결과: {$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed === 0 ? 0 : 1);

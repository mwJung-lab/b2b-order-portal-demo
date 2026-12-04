<?php
declare(strict_types=1);

/**
 * 발주서(CSV / XLSX) → 주문 행 목록
 *
 *  - CSV : 엑셀에서 저장한 CP949(EUC-KR) 파일과 UTF-8(BOM 포함) 파일을 모두 읽는다.
 *  - XLSX: 라이브러리 없이 ZipArchive + XML 로 첫 번째 시트만 읽는다. (zip 확장이 없으면 CSV 만 허용)
 *          압축 폭탄(작은 파일이 엄청나게 커지는 zip) 대비 항목 수·압축 해제 크기를 제한한다.
 *  - 열 순서는 자유. 머리글 행(상품코드·수량)을 찾아 그 열을 쓴다 → 양식에 참고용 열을 더해도 된다.
 *  - 수량이 빈 행은 건너뛴다 → 전체 상품이 채워진 양식에서 필요한 줄만 수량을 적으면 된다.
 *  - 형식 오류는 여기서 행별로 표시하고, 상품 존재·품절 여부는 백엔드가 판단한다.
 */
final class OrderSheet
{
    public const MAX_LINES     = 300;
    public const APP_MAX_BYTES = 1024 * 1024;

    private const HEADER_ALIASES = [
        'product_id' => ['상품코드', '상품 코드', 'product_id', 'productid', 'code'],
        'qty'        => ['수량', '주문수량', '주문 수량', 'qty', 'quantity'],
    ];

    private const XLSX_MAX_ENTRIES   = 200;
    private const XLSX_MAX_XML_BYTES = 20 * 1024 * 1024; // 압축 해제 후 크기 상한

    /** 이 서버에서 받을 수 있는 형식 */
    public static function types(): array
    {
        return class_exists(ZipArchive::class) ? Upload::SHEET_TYPES : ['csv' => Upload::SHEET_TYPES['csv']];
    }

    /**
     * @param array $file Upload::validate 결과 (ext, bytes)
     * @return array{0: ?array, 1: string}  [행 목록, 오류 문구]
     *   행: { row, product_id, qty(int|null), raw_qty, error }
     */
    public static function parse(array $file): array
    {
        try {
            $table = $file['ext'] === 'xlsx' ? self::readXlsx($file['bytes']) : self::readCsv($file['bytes']);
        } catch (RuntimeException $e) {
            return [null, $e->getMessage()];
        }

        return self::fromTable($table);
    }

    /* ───────── CSV ───────── */

    /** @return array<int, array<int,string>>  [시트 행 번호 => 셀 목록] */
    public static function readCsv(string $bytes): array
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3); // UTF-8 BOM
        } elseif (!mb_check_encoding($bytes, 'UTF-8')) {
            // 한글 엑셀의 "CSV(쉼표로 분리)" 저장은 CP949
            $converted = mb_convert_encoding($bytes, 'UTF-8', 'CP949');
            if (!mb_check_encoding($converted, 'UTF-8')) {
                throw new RuntimeException('파일 인코딩을 알 수 없습니다. UTF-8 또는 엑셀 기본(CP949) CSV 로 저장해 주세요.');
            }
            $bytes = $converted;
        }

        $fp = fopen('php://temp', 'r+b');
        fwrite($fp, $bytes);
        rewind($fp);

        $table = [];
        $rowNo = 0;
        while (($cells = fgetcsv($fp, null, ',', '"', '')) !== false) {
            $rowNo++;
            $table[$rowNo] = array_map(static fn ($c) => trim((string) $c), $cells);
            if ($rowNo > self::MAX_LINES + 50) {
                break; // 끝없이 큰 파일 방지 (행 수 초과는 fromTable 에서 안내)
            }
        }
        fclose($fp);

        return $table;
    }

    /* ───────── XLSX ───────── */

    public static function readXlsx(string $bytes): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('이 서버에서는 CSV 파일만 올릴 수 있습니다.');
        }

        // ZipArchive 는 파일 경로가 필요하다 → 임시 파일에 쓰고 바로 지운다
        $tmp = tempnam(sys_get_temp_dir(), 'sheet');
        file_put_contents($tmp, $bytes);
        $zip    = new ZipArchive();
        $opened = false;

        try {
            if ($zip->open($tmp, ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('엑셀 파일을 열 수 없습니다. 파일이 손상되었는지 확인해 주세요.');
            }
            $opened = true;
            if ($zip->numFiles > self::XLSX_MAX_ENTRIES) {
                throw new RuntimeException('엑셀 파일 구조가 올바르지 않습니다.');
            }

            $shared = [];
            if (($xml = self::zipXml($zip, 'xl/sharedStrings.xml', false)) !== null) {
                foreach ($xml->si as $si) {
                    // 서식이 섞인 문자열은 <r><t> 조각으로 나뉘어 있다 → 이어 붙인다 (윗주 <rPh> 는 제외)
                    $shared[] = isset($si->t) ? (string) $si->t : implode('', array_map('strval', $si->xpath('./*[local-name()="r"]/*[local-name()="t"]') ?: []));
                }
            }

            $sheet = self::zipXml($zip, self::firstSheetPath($zip), true);
            $table = [];
            foreach ($sheet->sheetData->row as $row) {
                $rowNo = (int) $row['r'];
                $cells = [];
                foreach ($row->c as $c) {
                    $col = self::columnIndex((string) $c['r']);
                    $val = match ((string) $c['t']) {
                        's'         => $shared[(int) $c->v] ?? '',
                        'inlineStr' => (string) $c->is->t,
                        default     => (string) $c->v,
                    };
                    $cells[$col] = trim($val);
                }
                if ($cells !== []) {
                    $table[$rowNo] = $cells + array_fill(0, max(array_keys($cells)) + 1, '');
                    ksort($table[$rowNo]);
                }
                if (count($table) > self::MAX_LINES + 50) {
                    break;
                }
            }

            return $table;
        } finally {
            if ($opened) {
                $zip->close(); // 열지 못한 객체를 닫으면 Error 가 나서 500 이 된다
            }
            @unlink($tmp);
        }
    }

    /** workbook.xml 의 첫 번째 시트 → 관계 파일에서 실제 경로 */
    private static function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = self::zipXml($zip, 'xl/workbook.xml', true);
        $rels     = self::zipXml($zip, 'xl/_rels/workbook.xml.rels', true);

        $sheet = $workbook->sheets->sheet[0] ?? null;
        $rid   = $sheet ? (string) ($sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '') : '';

        foreach ($rels->Relationship as $rel) {
            if ((string) $rel['Id'] === $rid) {
                $target = ltrim((string) $rel['Target'], '/');
                $path   = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                if (preg_match('#^xl/worksheets/[A-Za-z0-9_]+\.xml$#', $path)) {
                    return $path;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function zipXml(ZipArchive $zip, string $name, bool $required): ?SimpleXMLElement
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            if ($required) {
                throw new RuntimeException('엑셀 파일 구조가 올바르지 않습니다.');
            }
            return null;
        }
        if ($stat['size'] > self::XLSX_MAX_XML_BYTES) {
            throw new RuntimeException('엑셀 파일이 너무 큽니다. 필요한 행만 남겨 주세요.'); // 압축 폭탄 방지
        }

        $content = $zip->getFromName($name);
        // LIBXML_NONET: 외부 리소스를 불러오지 않는다 (XXE 방지 — libxml2 2.9+ 는 외부 엔티티를 기본으로 막는다)
        $xml = $content === false ? false : @simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException('엑셀 파일을 읽을 수 없습니다.');
        }

        return $xml;
    }

    /** "C12" → 2 (0부터) */
    private static function columnIndex(string $ref): int
    {
        $letters = preg_replace('/\d/', '', strtoupper($ref));
        $index   = 0;
        foreach (str_split($letters) as $ch) {
            $index = $index * 26 + (ord($ch) - 64);
        }

        return max(0, $index - 1);
    }

    /* ───────── 표 → 주문 행 ───────── */

    public static function fromTable(array $table): array
    {
        $cols = null;
        foreach (array_slice($table, 0, 10, true) as $rowNo => $cells) {
            $cols = self::findColumns($cells);
            if ($cols !== null) {
                $headerRow = $rowNo;
                break;
            }
        }
        if ($cols === null) {
            return [null, '머리글 행에서 "상품코드"와 "수량" 열을 찾지 못했습니다. 양식을 내려받아 사용해 주세요.'];
        }

        $lines = [];
        foreach ($table as $rowNo => $cells) {
            if ($rowNo <= $headerRow) {
                continue;
            }
            $code   = strtoupper(trim($cells[$cols['product_id']] ?? ''));
            $rawQty = trim($cells[$cols['qty']] ?? '');
            if ($rawQty === '') {
                continue; // 수량이 없는 행 = 주문하지 않는 상품
            }

            $qtyText = str_replace([',', ' '], '', $rawQty); // "1,000" 처럼 서식이 들어간 숫자
            $qty     = preg_match('/^\d+(\.0+)?$/', $qtyText) ? (int) $qtyText : null;

            $error = match (true) {
                $code === ''                         => '상품코드가 비어 있습니다',
                !preg_match('/^P\d{3,6}$/', $code)   => '상품코드 형식 오류',
                $qty === null                        => '수량은 숫자만 입력',
                $qty < 1 || $qty > BasketApi::MAX_QTY => '수량은 1~' . number_format(BasketApi::MAX_QTY),
                default                              => '',
            };

            $lines[] = ['row' => (int) $rowNo, 'product_id' => mb_substr($code, 0, 20), 'qty' => $qty, 'raw_qty' => mb_substr($rawQty, 0, 20), 'error' => $error];
        }

        if ($lines === []) {
            return [null, '수량이 입력된 행이 없습니다. 주문할 상품의 "수량" 칸을 채워 주세요.'];
        }
        if (count($lines) > self::MAX_LINES) {
            return [null, '한 번에 최대 ' . self::MAX_LINES . '행까지 주문할 수 있습니다. 파일을 나눠서 올려 주세요.'];
        }

        return [$lines, ''];
    }

    private static function findColumns(array $cells): ?array
    {
        $found = [];
        foreach ($cells as $i => $cell) {
            $key = mb_strtolower(trim((string) $cell));
            foreach (self::HEADER_ALIASES as $field => $aliases) {
                if (!isset($found[$field]) && in_array($key, $aliases, true)) {
                    $found[$field] = $i;
                }
            }
        }

        return count($found) === 2 ? $found : null;
    }

    /** 같은 상품이 여러 행에 있으면 행 번호 목록 (화면에서 "합산됨" 안내) */
    public static function duplicates(array $lines): array
    {
        $rows = [];
        foreach ($lines as $l) {
            if ($l['error'] === '') {
                $rows[$l['product_id']][] = $l['row'];
            }
        }

        return array_filter($rows, static fn ($r) => count($r) > 1);
    }
}

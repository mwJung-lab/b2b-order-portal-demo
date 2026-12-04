# 로컬 개발 서버 2개 실행 (Windows PowerShell)
#   웹(BFF) : http://127.0.0.1:8080
#   Mock API: http://127.0.0.1:8081
# 종료: 열린 두 PHP 창을 닫으면 됩니다.

$root = $PSScriptRoot
$requiredExt = @('curl', 'openssl', 'mbstring', 'fileinfo')

# ── 1. 필요한 확장(curl/openssl/mbstring)이 켜진 PHP 찾기 ───────────────
# 우선순위: 환경변수 PHP_BIN → C:\php84 → PATH 에 있는 php 들
# (PATH 의 php 가 php.ini 없이 설치된 경우 확장이 꺼져 있어 실행이 실패하므로 하나씩 검사한다)
$candidates = @()
if ($env:PHP_BIN) { $candidates += $env:PHP_BIN }
$candidates += 'C:\php84\php.exe'
$candidates += @(Get-Command php -All -ErrorAction SilentlyContinue | ForEach-Object { $_.Source })

$php = $null
$checkCode = 'foreach ([' + (($requiredExt | ForEach-Object { "'$_'" }) -join ',') + '] as $e) { if (!extension_loaded($e)) { echo $e, PHP_EOL; } }'

foreach ($c in ($candidates | Where-Object { $_ -and (Test-Path $_) } | Select-Object -Unique)) {
    $missing = & $c -d display_startup_errors=0 -r $checkCode 2>$null
    if ($LASTEXITCODE -eq 0 -and -not $missing) {
        $php = $c
        break
    }
    Write-Host "건너뜀: $c (꺼진 확장: $($missing -join ', '))"
}

if (-not $php) {
    Write-Host ''
    Write-Host 'curl / openssl / mbstring / fileinfo 확장이 켜진 PHP 를 찾지 못했습니다.'
    Write-Host 'README 의 "실행 방법 > Windows" 를 참고해 php.ini 를 설정하세요.'
    exit 1
}

Write-Host "PHP: $php"

# ── 2. 포트 사용 중인지 확인 ───────────────────────────────────
foreach ($port in 8080, 8081) {
    $busy = Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue
    if ($busy) {
        Write-Host "포트 $port 를 이미 다른 프로그램(PID $($busy[0].OwningProcess))이 사용 중입니다. 기존 PHP 창을 닫고 다시 실행하세요."
        exit 1
    }
}

# ── 3. .env 준비 후 실행 ───────────────────────────────────────
if (-not (Test-Path "$root\.env")) {
    Copy-Item "$root\.env.example" "$root\.env"
    Write-Host '.env 가 없어 .env.example 을 복사했습니다.'
}

Start-Process $php -ArgumentList '-S', '127.0.0.1:8081', 'mock-api/router.php' -WorkingDirectory $root
Start-Process $php -ArgumentList '-S', '127.0.0.1:8080', '-t', 'public' -WorkingDirectory $root

Write-Host '웹: http://127.0.0.1:8080  (데모 계정 demo / demo1234)'

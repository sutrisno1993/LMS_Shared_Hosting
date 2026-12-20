# Pattern-based security scanner for LMS (candidates only, review manually)
param(
    [string]$Root = (Resolve-Path "$PSScriptRoot\..\..\..\..").Path,
    [string]$Php = "C:\xampp\php\php.exe"
)

Set-Location $Root
$targets = @("app", "routes", "config", "bootstrap", "resources\js", "resources\views", "database\seeders")

$checks = [ordered]@{
    "SQL raw / interpolasi"       = 'DB::raw\(|whereRaw\(|selectRaw\(|orderByRaw\(|havingRaw\(|DB::statement\(|DB::select\(|DB::unprepared\('
    "orderBy dari request"        = 'orderBy\(\s*\$request|->orderBy\(\s*\$(sort|column|order)'
    "Mass assignment request->all" = '(create|update|fill|forceFill|insert)\(\s*\$request->(all|input)\(\s*\)'
    "Guarded kosong"              = '\$guarded\s*=\s*\[\s*\]'
    "Command exec"                = '\b(exec|shell_exec|system|passthru|proc_open|popen)\s*\('
    "File ops dari input"         = '(Storage::(download|get|delete)|file_get_contents|unlink|readfile|response\(\)->download)\s*\(.*\$request'
    "find() tanpa scope (IDOR?)"  = '::(find|findOrFail)\(\s*\$(request|id)'
    "Blade unescaped"             = '\{!!'
    "Vue v-html"                  = 'v-html'
    "Hardcoded secret"            = '(password|secret|api_key|apikey|token)\s*[=:]\s*[''"][^''"]{4,}[''"]'
    "Debug sisa"                  = '\b(dd|dump|var_dump|print_r|phpinfo)\s*\('
    "withoutMiddleware / CSRF except" = 'withoutMiddleware|validateCsrfTokens\(|except\s*:'
}

foreach ($name in $checks.Keys) {
    Write-Host "`n=== $name ===" -ForegroundColor Cyan
    $hits = Get-ChildItem $targets -Recurse -File -Include *.php, *.vue, *.js -ErrorAction SilentlyContinue |
        Select-String -Pattern $checks[$name] -ErrorAction SilentlyContinue
    if ($hits) {
        $hits | ForEach-Object { "{0}:{1}: {2}" -f ($_.Path.Replace("$Root\", "")), $_.LineNumber, $_.Line.Trim() }
    } else { Write-Host "(tidak ada)" }
}

Write-Host "`n=== Routes tanpa middleware auth (cek manual) ===" -ForegroundColor Cyan
if (Test-Path $Php) {
    & $Php artisan route:list --except-vendor --json 2>$null | ConvertFrom-Json |
        Where-Object { -not ($_.middleware -match 'auth') } |
        ForEach-Object { "{0,-8} {1}  -> {2}" -f $_.method, $_.uri, $_.action }
} else { Write-Host "PHP tidak ditemukan di $Php" }

Write-Host "`n=== File sensitif yang di-track git ===" -ForegroundColor Cyan
git ls-files | Select-String -Pattern '(^|/)\.env|\.sql$|hash\.php|test_db\.php|test_pdo\.php|temp_tinker\.php|TOKEN|\.key$'

Write-Host "`n=== File PHP debug di public/ ===" -ForegroundColor Cyan
Get-ChildItem public -Recurse -File -Include *.php | Where-Object Name -ne 'index.php' | ForEach-Object FullName

Write-Host "`n=== composer audit ===" -ForegroundColor Cyan
if (Get-Command composer -ErrorAction SilentlyContinue) { composer audit --no-interaction } else { Write-Host "composer tidak ada di PATH" }

Write-Host "`n=== npm audit (production deps) ===" -ForegroundColor Cyan
if (Get-Command npm -ErrorAction SilentlyContinue) { npm audit --omit=dev } else { Write-Host "npm tidak ada di PATH" }

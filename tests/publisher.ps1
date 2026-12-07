$ErrorActionPreference = 'Stop'
$tokens = $null
$errors = $null
$path = Join-Path (Split-Path -Parent $PSScriptRoot) 'scripts/publish.ps1'
$ast = [System.Management.Automation.Language.Parser]::ParseFile($path,[ref]$tokens,[ref]$errors)
if ($errors.Count -gt 0) { throw ($errors | Out-String) }
# Extract only the two checked-in functions; never execute the publisher itself.
$functions = $ast.FindAll({ param($x) $x -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $x.Name -in @('Get-ExactRun','Watch-ExactRun') },$true)
if ($functions.Count -ne 2) { throw 'Expected two functions' }
foreach ($fn in $functions) { Invoke-Expression $fn.Extent.Text }
$Repo = 'felipewatter/remote-update-auditor'
$sha = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'
function gh {
    $global:LASTEXITCODE = 0
    @"
[
{"databaseId":111,"headBranch":"main","headSha":"$sha","event":"push","status":"completed","conclusion":"success","createdAt":"2026-12-07T16:00:00Z"},
{"databaseId":222,"headBranch":"v1.1.0","headSha":"$sha","event":"push","status":"completed","conclusion":"success","createdAt":"2026-12-07T16:01:00Z"},
{"databaseId":333,"headBranch":"v1.1.0","headSha":"$sha","event":"workflow_dispatch","status":"completed","conclusion":"success","createdAt":"2026-12-07T16:02:00Z"}
]
"@
}
function Invoke-Checked {
    param([string]$Command,[string[]]$Arguments)
    if ($Command -ne 'gh' -or $Arguments[2] -ne '222' -or $Arguments.Count -ne 6) { throw "Wrong run invocation: $Arguments" }
    $script:watched = $true
}
if ((Get-ExactRun 'main' $sha).databaseId -ne 111) { throw 'Wrong main run' }
if ((Get-ExactRun 'v1.1.0' $sha).databaseId -ne 222) { throw 'Wrong tag run' }
if ($null -ne (Get-ExactRun 'missing' $sha)) { throw 'Unexpected run' }
$script:watched = $false
Watch-ExactRun 'v1.1.0' $sha
if (-not $script:watched) { throw 'Watch not invoked' }
Write-Host 'PASS: syntax and exact run selection (multiple run IDs, branch/tag, event)'

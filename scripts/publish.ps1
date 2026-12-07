<#
.SYNOPSIS
  Publish the prepared repository to an already-created empty public GitHub repo.
  Use -Phase Source first, then -Phase Release only after main CI is green.
  Requires Git and GitHub CLI, with gh auth login and git authentication configured.
#>
param([ValidateSet('Source','Release')][string]$Phase = 'Source')
$ErrorActionPreference = 'Stop'
$Repo = 'felipewatter/remote-update-auditor'
$Remote = "https://github.com/$Repo.git"
$Tag = 'v1.0.0'
function Invoke-Checked {
    param([string]$Command, [string[]]$Arguments)
    & $Command @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$Command failed (exit $LASTEXITCODE)." }
}
Push-Location (Split-Path -Parent $PSScriptRoot)
try {
    $metaText = gh repo view $Repo --json nameWithOwner,visibility
    if ($LASTEXITCODE -ne 0) { throw 'Create the empty public repository first.' }
    $meta = $metaText | ConvertFrom-Json
    if ($meta.visibility -ne 'PUBLIC' -or $meta.nameWithOwner -ne $Repo) { throw 'Unexpected repository or visibility.' }
    $refs = git ls-remote --heads --tags $Remote
    if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect remote refs.' }
    if ($Phase -eq 'Source') {
        if ($refs) { throw 'Remote is not empty; refusing to overwrite or merge.' }
        if (Test-Path .git) { throw 'Local Git metadata exists; inspect before proceeding.' }
        Invoke-Checked 'git' @('init','-b','main')
        Invoke-Checked 'git' @('add','--all')
        Invoke-Checked 'git' @('commit','-m','feat: initial Remote Update Auditor open-source release')
        Invoke-Checked 'git' @('remote','add','origin',$Remote)
        Invoke-Checked 'git' @('push','-u','origin','main')
        & "$PSScriptRoot/topics.ps1"
        Write-Host 'Source published. Review Actions CI on main before running -Phase Release.'
        Write-Host "https://github.com/$Repo/actions"
    } else {
        if (-not (Test-Path .git)) { throw 'Use the original source checkout.' }
        $origin = git remote get-url origin
        if ($LASTEXITCODE -ne 0 -or $origin -ne $Remote) { throw 'Unexpected Git origin.' }
        $dirty = git status --porcelain
        if ($LASTEXITCODE -ne 0 -or $dirty) { throw 'Working tree must be clean.' }
        $head = git rev-parse HEAD
        if ($LASTEXITCODE -ne 0) { throw 'Cannot determine commit.' }
        $branch = git branch --show-current
        if ($LASTEXITCODE -ne 0 -or $branch -ne 'main') { throw 'Switch to main first.' }
        $remoteHead = git ls-remote $Remote refs/heads/main
        if ($LASTEXITCODE -ne 0 -or -not $remoteHead -or (($remoteHead -split '\s+')[0] -ne $head)) { throw 'Local main and remote main differ.' }
        $existingTag = git ls-remote $Remote "refs/tags/$Tag"
        if ($LASTEXITCODE -ne 0 -or $existingTag) { throw 'Tag exists or cannot be verified.' }
        $runsText = gh run list --repo $Repo --workflow ci.yml --branch main --commit $head --limit 10 --json status,conclusion,headSha
        if ($LASTEXITCODE -ne 0) { throw 'Cannot verify Actions.' }
        $runs = $runsText | ConvertFrom-Json
        $latest = @($runs)[0]
        if (-not $latest -or $latest.headSha -ne $head -or $latest.status -ne 'completed' -or $latest.conclusion -ne 'success') { throw 'Latest main CI for this commit is not successful.' }
        Invoke-Checked 'git' @('tag','-a',$Tag,'-m',"Remote Update Auditor $Tag")
        Invoke-Checked 'git' @('push','origin',"refs/tags/$Tag")
        Write-Host "Tag pushed. Release workflow must pass before the ZIP is published: https://github.com/$Repo/actions"
    }
} finally { Pop-Location }

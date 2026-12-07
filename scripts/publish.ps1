<#
.SYNOPSIS
  Publish or resume publication of Remote Update Auditor without force-pushing.
  Source initializes only an empty public repository. Release requires a clean main
  checkout identical to remote main, a passing CI run for that commit, and the
  correct version tag. A pre-existing verified release is accepted, never replaced.
#>
param([ValidateSet('Source','Release')][string]$Phase = 'Source')
$ErrorActionPreference = 'Stop'
$Repo = 'felipewatter/remote-update-auditor'
$Remote = "https://github.com/$Repo.git"
function Invoke-Checked {
    param([string]$Command,[string[]]$Arguments)
    & $Command @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$Command failed (exit $LASTEXITCODE)." }
}
function Get-ExactRun {
    param([string]$Ref,[string]$Sha)
    $json = gh run list --repo $Repo --workflow ci.yml --branch $Ref --commit $Sha --event push --limit 20 --json databaseId,headBranch,headSha,event,status,conclusion,createdAt
    if ($LASTEXITCODE -ne 0) { throw 'Cannot query Actions.' }
    # PS 5.1 emits a JSON array as one pipeline object; PS 7 can enumerate it.
    # Assign first, then explicitly enumerate its elements in a separate pipeline.
    $parsed = ConvertFrom-Json -InputObject ($json -join [Environment]::NewLine)
    $runs = @(@($parsed) | Where-Object { $_.headBranch -eq $Ref -and $_.headSha -eq $Sha -and $_.event -eq 'push' } | Sort-Object createdAt,databaseId -Descending)
    if ($runs.Count -eq 0) { return $null }
    return $runs[0]
}
function Watch-ExactRun {
    param([string]$Ref,[string]$Sha)
    $run = $null
    for ($i = 0; $i -lt 30; $i++) {
        $run = Get-ExactRun $Ref $Sha
        if ($null -ne $run) { break }
        Start-Sleep -Seconds 4
    }
    if ($null -eq $run -or ([string]$run.databaseId) -notmatch '^\d+$') { throw "No unambiguous CI run for $Ref / $Sha." }
    Invoke-Checked 'gh' @('run','watch',[string]$run.databaseId,'--repo',$Repo,'--exit-status')
    Write-Host "CI passed: $Ref ($($run.databaseId))" -ForegroundColor Green
}
Push-Location (Split-Path -Parent $PSScriptRoot)
try {
    $header = Get-Content -Raw 'remote-update-auditor/remote-update-auditor.php'
    if ($header -notmatch '(?m)^\s*\* Version: (\d+\.\d+\.\d+)\s*$') { throw 'Invalid version header.' }
    $Tag = "v$($Matches[1])"
    $metaText = gh repo view $Repo --json nameWithOwner,visibility
    if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect remote repository.' }
    $meta = $metaText | ConvertFrom-Json
    if ($meta.visibility -ne 'PUBLIC' -or $meta.nameWithOwner -ne $Repo) { throw 'Unexpected repository or visibility.' }
    if ($Phase -eq 'Source') {
        $refs = git ls-remote --heads --tags $Remote
        if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect remote refs.' }
        if ($refs) { throw 'Remote is not empty; refusing to overwrite or merge.' }
        if (Test-Path .git) { throw 'Local Git metadata exists; inspect before proceeding.' }
        Invoke-Checked 'git' @('init','-b','main')
        Invoke-Checked 'git' @('add','--all')
        Invoke-Checked 'git' @('commit','-m','feat: initial Remote Update Auditor open-source release')
        Invoke-Checked 'git' @('remote','add','origin',$Remote)
        Invoke-Checked 'git' @('push','-u','origin','main')
        & "$PSScriptRoot/topics.ps1"
        Write-Host "Source published: https://github.com/$Repo/actions"
        return
    }
    if (-not (Test-Path .git)) { throw 'Use the source checkout.' }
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
    Watch-ExactRun 'main' $head
    $existingTag = git ls-remote $Remote "refs/tags/$Tag" "refs/tags/$Tag^{}"
    if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect remote tag.' }
    if ($existingTag) {
        $peeled = @($existingTag | Where-Object { $_ -match '\^\{\}$' })
        $actual = if ($peeled.Count -gt 0) { ($peeled[0] -split '\s+')[0] } else { (@($existingTag)[0] -split '\s+')[0] }
        if ($actual -ne $head) { throw 'Existing tag points to another commit; refusing to move it.' }
        Write-Host "Tag already exists on this commit; resuming validation."
    } else {
        $localTag = git tag --list $Tag
        if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect local tag.' }
        if ($localTag) {
            $tagCommit = git rev-list -n 1 $Tag
            if ($LASTEXITCODE -ne 0 -or $tagCommit -ne $head) { throw 'Local tag points elsewhere.' }
        } else { Invoke-Checked 'git' @('tag','-a',$Tag,'-m',"Remote Update Auditor $Tag") }
        Invoke-Checked 'git' @('push','origin',"refs/tags/$Tag")
    }
    $release = gh release view $Tag --repo $Repo --json tagName,isDraft,isPrerelease,assets,url 2>$null
    if ($LASTEXITCODE -ne 0) {
        Watch-ExactRun $Tag $head
        $release = gh release view $Tag --repo $Repo --json tagName,isDraft,isPrerelease,assets,url
    }
    if ($LASTEXITCODE -ne 0) { throw 'CI passed but release is not visible.' }
    $release = $release | ConvertFrom-Json
    $names = @($release.assets | ForEach-Object { $_.name })
    if ($release.isDraft -or $release.isPrerelease -or $release.tagName -ne $Tag -or $names -notcontains "remote-update-auditor-$($Tag.Substring(1)).zip" -or $names -notcontains 'SHA256SUMS.txt') { throw 'Release is incomplete.' }
    Write-Host $release.url -ForegroundColor Green
} finally { Pop-Location }

# Adds topics to this public repository only; does not replace existing topics.
$ErrorActionPreference = 'Stop'
$Repo = 'felipewatter/remote-update-auditor'
$Topics = 'wordpress,wordpress-plugin,php,cybersecurity,information-security,security-audit,update-auditor,patch-management,wordpress-security,vulnerability-management,security-operations,devsecops,security-tool,wordpress-themes,wordpress-plugins,open-source'
$visibility = gh repo view $Repo --json visibility --jq '.visibility'
if ($LASTEXITCODE -ne 0 -or $visibility -ne 'PUBLIC') { throw 'Target repository is not accessible and public.' }
gh repo edit $Repo --add-topic $Topics
if ($LASTEXITCODE -ne 0) { throw 'Topic update failed.' }
gh repo view $Repo --json url,visibility,repositoryTopics
if ($LASTEXITCODE -ne 0) { throw 'Topic verification failed.' }

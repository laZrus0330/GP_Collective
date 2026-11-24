# GP Collective — Background Security Monitoring & Maintenance Setup

This guide details how to configure the automated maintenance daemon (`scripts/monitor.php`) on Windows using **Windows Task Scheduler**.

---

## 1. Overview of Automated Tasks

The `scripts/monitor.php` script executes automatically on a recurring schedule to maintain system performance and security:

| Task | Frequency | Action |
|---|---|---|
| **Purge Expired OTPs** | Every run | Deletes one-time passwords from `otps` table expired $> 24$ hours. |
| **Prune Settled Login Attempts** | Every run | Deletes settled entries from `login_attempts` $> 7$ days old to keep lockout checks instantaneous. |
| **Audit Log Retention** | Every run | Retains 90 days of `security_events` while pruning older archival data. |
| **Expire Stale Registrations** | Every run | Flags student registrations in `users` with `status = 'pending'` older than 7 days as `inactive`. |
| **Threat Spike Detection** | Every run | Scans for $\ge 10$ failed logins or $\ge 3$ lockouts in the past hour; logs a `critical` security incident and dispatches an alert email to the security response team. |

---

## 2. Windows Task Scheduler Setup

### Option A: 1-Click PowerShell Command (Recommended)

Open **PowerShell as Administrator** and execute:

```powershell
$Action = New-ScheduledTaskAction -Execute "C:\xampp\php\php.exe" -Argument "C:\xampp\htdocs\GP_Collective\scripts\monitor.php >> C:\xampp\htdocs\GP_Collective\uploads\monitoring.log 2>&1"
$Trigger = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 15) -RepetitionDuration ([TimeSpan]::MaxValue)
$Settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable
Register-ScheduledTask -TaskName "GPCollective_SecurityMonitor" -Action $Action -Trigger $Trigger -Settings $Settings -Description "GP Collective automated security maintenance and intrusion detection"
```

---

### Option B: Using Command Prompt (`schtasks.exe`)

Open **cmd.exe as Administrator** and run:

```cmd
schtasks /create /tn "GPCollective_SecurityMonitor" /tr "\"C:\xampp\php\php.exe\" \"C:\xampp\htdocs\GP_Collective\scripts\monitor.php\"" /sc MINUTE /mo 15 /ru "SYSTEM"
```

---

### Option C: Manual GUI Setup via Task Scheduler

1. Press <kbd>Win</kbd> + <kbd>R</kbd>, type `taskschd.msc`, and press **Enter**.
2. In the right panel, click **Create Task...**
3. **General Tab:**
   - Name: `GPCollective_SecurityMonitor`
   - Select: **Run whether user is logged on or not**
4. **Triggers Tab:**
   - Click **New...**
   - Begin the task: **On a schedule**
   - Under Advanced settings, check **Repeat task every:** `15 minutes` for a duration of: `Indefinitely`.
5. **Actions Tab:**
   - Click **New...**
   - Action: **Start a program**
   - Program/script: `C:\xampp\php\php.exe`
   - Add arguments: `C:\xampp\htdocs\GP_Collective\scripts\monitor.php`
6. Click **OK** to save.

---

## 3. Manual Testing & Verification

You can test-run the monitor script at any time directly from PowerShell or Command Prompt:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\GP_Collective\scripts\monitor.php
```

### Sample Output:
```text
====================================================================
 [GP Collective] Security Maintenance & Anomaly Monitor
 Execution Time: 2026-10-30 20:55:00
====================================================================

[1/5] Purging expired OTP records (> 24 hours old)... Done. (0 records removed)
[2/5] Pruning settled login attempts (> 7 days old)... Done. (0 records removed)
[3/5] Cleaning security events older than 90 days... Done. (0 records pruned)
[4/5] Archiving unverified pending student registrations (> 7 days)... Done. (0 unverified accounts marked inactive)
[5/5] Scanning for attack spikes & brute-force anomalies (past 1 hour)... Clean. (0 failed logins, 0 lockouts in past hour)

====================================================================
 Maintenance Summary:
   - Expired OTPs Purged:           0
   - Settled Login Attempts Pruned: 0
   - Old Audit Events Pruned:       0
   - Stale Registrations Expired:   0
   - Security Anomalies Flagged:    0
 Completed in 0.042 seconds at 2026-10-30 20:55:00
====================================================================
```

---

## 4. Viewing Maintenance Logs

Every scheduled run automatically writes an entry to the `security_events` table with `event_type = 'maintenance_completed'` and can be reviewed in real time via the **Admin Portal** under:
- **Administration** $\rightarrow$ **Security Monitoring** (`admin/monitoring.php`)
- Filter by `event_type: maintenance_completed` or `severity: info` / `critical`.


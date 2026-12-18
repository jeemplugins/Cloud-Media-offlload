# sde: media-backup
Built CMO_Backup (includes/class-backup.php), admin AJAX start/step, admin-post download/delete, Health & Repair section, settings export without secrets, uninstall cleanup, 24 h cleanup cron.
Debugging (/engineering:debug) findings fixed: (1) single zip rewrite cost grows linearly per close → split into 500 MB parts; (2) "could not be found anywhere" conflated download failures with missing files → per-file reasons.
Known limit: a single file whose cloud download takes longer than the PHP time limit will fail that batch; "Continue backup" retries it.

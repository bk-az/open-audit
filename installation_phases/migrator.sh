# Runs every migration in installation_phases/migrations/, in name order, on each install and upgrade.
# Nothing records which ones ran, so each migration must be safe to run again.
for migration in ./installation_phases/migrations/*.sql; do
    logmsg "Running migration $(basename "$migration") on $database."
    if ! mysql -u "$username" -p"$password" -h "$hostname" "$database" <"$migration" >>"$LOGFILE" 2>&1; then
        logmsg "WARNING - Could not run migration $(basename "$migration") on $database."
    fi
done

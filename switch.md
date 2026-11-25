mv .env.switch .env && systemctl reload php\*-fpm && pm2 restart socket

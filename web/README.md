# GTT web (React + Vite)

Mobile-first front-end. Week 1 has the duty calculator; the Aaj, Clients
and Settings tabs are placeholders.

```
cd web
npm install
npm run dev      # http://localhost:5173, proxies /api to php -S 127.0.0.1:8000
npm run build    # writes ../app/, which is committed
```

`../app/` is committed on purpose: Hostinger shared hosting has no build
step, so the built files are what gets deployed and served at `/app/`.
Run `npm run build` and commit `app/` whenever `web/src` changes.

The app talks only to the PHP API in `../api/` (`hs.php`, `chapters.php`,
`calc.php`).

# Running on a physical Android phone (debug)

A debug build with no `--dart-define` talks to `http://10.0.2.2:8000/api/v1`.
`10.0.2.2` is the Android EMULATOR alias for the host machine; on a physical
phone it never connects, so the app shows the Connection Lost screen.

## 1. Start the API so the phone can reach it

`php artisan serve` listens on `127.0.0.1` only. Bind all interfaces:

```
php artisan serve --host=0.0.0.0 --port=8000
```

Allow the port through Windows Firewall (run once, elevated; this is
documentation, nothing in the repo runs it):

```
netsh advfirewall firewall add rule name="OMR dev 8000" dir=in action=allow protocol=TCP localport=8000
```

Phone and PC must be on the same Wi-Fi network.

## 2. Check reachability from the phone

Open `http://<PC-LAN-IP>:8000/api/v1/health` in the phone's browser. Expected:
`{"status":"ok","service":"one-more-rep","api":"v1"}`. If it does not load, the
server binding, firewall or network is the problem, not the app.

## 3. Run the app against the PC

Find the PC's LAN IP (`ipconfig`; example below: `192.168.1.2`), then either:

```
flutter run --dart-define=API_BASE_URL=http://192.168.1.2:8000/api/v1
flutter run --dart-define=API_HOST=192.168.1.2
```

`API_HOST` is a debug-only shortcut for `http://<host>:8000/api/v1`.
`API_BASE_URL` wins when both are set. Trailing slashes are trimmed and the
`/api/v1` prefix is added when missing.

## Cleartext (http) policy

Android 9+ blocks plain http. The `debug` and `profile` source sets
(`android/app/src/{debug,profile}`) carry a `network_security_config.xml` and
`usesCleartextTraffic="true"`. The main manifest (release) has neither, so
release builds stay https-only; they additionally require an https
`API_BASE_URL` (see `lib/core/app_config.dart`). TLS verification is never
relaxed.

## Reading the Connection Lost screen

| Status line | Meaning |
|---|---|
| No internet connection. Turn on Wi-Fi or mobile data. | interface down, or DNS fails |
| Unable to reach One More Rep servers. | host answered "refused", wrong service, or non-200 health |
| Connection timed out. | no answer within about 5s (wrong IP, firewall) |

Debug builds on the default emulator URL also show the hint to pass
`--dart-define=API_BASE_URL=http://<your-PC-LAN-IP>:8000/api/v1`.

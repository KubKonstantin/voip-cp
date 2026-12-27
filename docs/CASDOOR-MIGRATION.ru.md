# Настройка Casdoor

Параметры SSO читаются из окружения PHP-FPM, а не из исходников.

| Переменная | Назначение |
|---|---|
| OCP_AUTH_MODE | casdoor (по умолчанию) или local |
| CASDOOR_ENDPOINT | HTTPS URL вашего IdP |
| CASDOOR_CLIENT_ID | идентификатор приложения |
| CASDOOR_CLIENT_SECRET | секрет приложения (не коммитить) |
| CASDOOR_ORGANIZATION | организация |
| CASDOOR_APPLICATION | приложение |
| CASDOOR_REDIRECT_URI | точный зарегистрированный callback `https://your-cp.example.org/cp/casdoor_callback.php` |
| CASDOOR_SCOPE | по умолчанию openid profile email |
| CASDOOR_USERNAME_CLAIM | по умолчанию preferred_username |

Переменные MYSQL_HOST, MYSQL_PORT, MYSQL_USER, MYSQL_PASSWORD, MYSQL_DATABASE
задаются локально; пользователя Casdoor необходимо завести в таблице
ocp_admin_privileges. Для standalone deployment см. конфигурацию и SQL-схемы
OpenSIPS CP. Встроенный login при OCP_AUTH_MODE=local использует прежнюю модель
прав CP, без обращения к Casdoor.

В обоих интерфейсах используется одна PHP-сессия. Не регистрируйте второй
OAuth callback для /cp-next/. Если пользователь не вошёл, новый интерфейс
отправит на старый экран входа. За reverse proxy сохраните cookie path=/ и
используйте HTTPS.

`docker/php/ocp-fpm.conf` содержит явный allowlist окружения. При ошибках TLS
проверьте системный bundle /etc/ssl/certs/ca-certificates.crt и доверие к CA;
не отключайте проверку сертификатов. Не логируйте OAuth token, code, client
secret и профиль. В общем access log исключите query string callback.

Тест на локальном mock IdP и временной тестовой БД:
`python3 docs/tests/test_casdoor.py`. Production credentials не используются.

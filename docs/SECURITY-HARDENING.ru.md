# OpenSIPS CP 9.3.6 — security revision v2

Основа: opensips-cp-9.3.6-adapted.zip, сохранены Casdoor, MySQL env, nginx/PHP-FPM.

## Что изменено

- PHP CLI/FPM и модули из основного исходного пакета PHP: нижняя граница `8.4.28-1~deb13u1`. nginx и nginx-common: `1.26.3-3+deb13u12`. Используется сравнение Debian-версий после установки: более свежие версии разрешены, старые останавливают сборку. APCu имеет отдельную нумерацию и не сравнивается с версией PHP.
- Git и PHP-PEAR убраны из Dockerfile; если присутствуют в базовом образе, удаляются. Статический поиск не обнаружил использования в PHP-приложении; полный тест всех модулей нужен после сборки.
- jQuery 3.7.1 — полный локальный upstream bundle, SHA-256 `fc9a93dd241f6b045cbff0481cf4e1901becd0e12fb45166a8f17f95823f0b1a`, соответствует публичному SRI `sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=`. Gridster 0.7.0 сохранён для совместимости, заменён удалённый метод `.size()` на `.length`. Остальные API Gridster протестированы в Chromium. Gridster не объявляется свободным от CVE.
- D3 7.9.0: старые три JS bundle удалены; мигрированы CSV promises, pointer, brush event, leastIndex, group, arc, ease, Object.entries, обновление нескольких серий, локальные области видимости и ID clipPath. Один локальный D3 bundle на PHP-ответ. Из-за отсутствия сетевого доступа в среде подготовки архив содержит установщик D3, а не сам скачанный D3. При сборке обязательна загрузка и проверка закреплённого SHA-512 оригинального npm-архива, затем извлекаются только JS и LICENSE. Никакого npm/Node.js в runtime.
- Демонстрационный CSV прежнего bar chart перенесён локально (данные исходного URL сохранены: https://raw.githubusercontent.com/holtzy/data_to_viz/master/Example_dataset/7_OneCatOneNum_header.csv). Google Fonts удалены, заменены системным sans-serif; возможна небольшая разница внешнего вида. В браузере не загружаются внешние CDN.
- Дополнительно: TOTP QR формируется локальным qrencode, ключ передаётся по stdin, PNG отображается data URI; есть ручной ввод ключа при недоступности генератора. Это устраняет отправку TOTP seed в прежний api.qrserver.com. Добавлен пакет qrencode, на 04.12.2026 Debian Security Tracker не показывает известных CVE для него. Реальный бинарник в этой среде недоступен, проверить при сборке.
- APT использует signed-by и запрещает небезопасные/неподписанные репозитории. По умолчанию используются официальные подписанные Debian main и security. HTTP-источники не содержат секретов, подлинность метаданных проверяет APT по подписи Release. URL можно переопределить через APT_REPOSITORY и APT_SECURITY_REPOSITORY (при HTTPS базовый образ должен доверять CA). Не отключайте проверку подписи и TLS.
- Базовый образ обязателен в виде image@sha256:...; Dockerfile/CI не имеют fallback на плавающий тег. Реальный digest не был доступен в среде подготовки.
- Тег приложения в CI, Compose и build-and-run.sh: `9.3.6-v2-dual`; предыдущий v2 не перезаписывается. В публичной CI конфигурации не используется встроенный список исключений; зелёный статус сканирования не означает Zero CVE.

## Настройка базового образа и APT

На доверенной машине с Docker (после docker login, если используется частный registry):

```sh
export BASE_IMAGE="$(sh docker/resolve-base-image.sh)"
printf '%s\n' "$BASE_IMAGE"
```

Сверьте digest с утверждённым образом и сохраните неизменяемое значение в GitLab CI/CD Variables (`BASE_IMAGE`). Не разрешайте заново получать тег на каждом CI-запуске: это уничтожит закрепление. Для ручной сборки используйте тот же утверждённый digest.

Если Nexus транслирует исходный Debian InRelease, встроенного Debian archive keyring достаточно. Если он подписывает метаданные своим ключом, получите публичный ключ из доверенного корпоративного источника, сверьте fingerprint вне репозитория и поместите бинарный GPG keyring в `docker/apt/nexus.gpg`. Для GitLab можно использовать File variable `NEXUS_APT_KEY_FILE`. Закрытый ключ не нужен. При ошибке подписи исправьте зеркало, не возвращайте trusted=yes. Зеркало должно включать актуальные обновления Trixie (включая security), иначе проверка минимальной версии заблокирует сборку. APT_SECURITY_REPOSITORY задаёт отдельный trixie-security source; если кастомное зеркало уже включает обновления безопасности, передайте пустое значение. Оба источника проверяются настроенным публичным keyring.

## D3 без CDN и без доступа к публичному npm

По умолчанию архив D3 7.9.0 скачивается один раз при сборке по HTTPS из registry.npmjs.org. Если доступ закрыт, либо передайте HTTPS URL оригинального tarball из внутреннего npm/Nexus через `D3_TARBALL_URL`, либо скачайте оригинальный `d3-7.9.0.tgz` доверенным способом и положите в `docker/vendor/`. В обоих случаях проверяется один и тот же SHA-512 (см. install-d3.sh). Неверные байты, недоступная сеть при отсутствии локального архива и ошибки подписи блокируют сборку. В браузере и при запуске контейнера загрузки D3 извне нет.

## Сборка

```sh
# BASE_IMAGE уже установлен на утверждённый digest
sh docker/check-base-image.sh
docker build --build-arg "BASE_IMAGE=$BASE_IMAGE" \
  -t voip-opensips-cp:9.3.6-v2-dual .
docker compose up -d --force-recreate --pull never
```

Для кастомного зеркала передайте также `--build-arg APT_REPOSITORY=...` и при необходимости `--build-arg D3_TARBALL_URL=...`. `build-and-run.sh` передаёт эти переменные. Заполните .env по шаблону .env.example, не копируйте его в образ.

## Проверки

Фактически выполнено здесь: 502 PHP-файла проходят php -l (PHP 8.4.24); SSO mock regression PASS; PHP-рендеринг и Node --check всех семи chart templates PASS; настоящий Chromium + jQuery 3.7.1 + Gridster — добавление, подсчёт, сериализация, lock/unlock и drag PASS. YAML разобран; shell syntax PASS. D3 browser test пропущен из-за отсутствия проверенного bundle, Docker/Kaniko/Harbor/Nexus и PHP-FPM реальной сборки не проверены. Не подтверждено отсутствие CVE в конечном образе.

После сборки скопируйте локальный D3 bundle из образа для теста, либо используйте install-d3.sh с тем же tarball. Затем выполните `python3 docs/tests/test_frontend.py --require-d3` (Playwright, Chromium, PHP CLI, Node нужны на тестовой машине, не в runtime image). Проверьте живые графики, refresh/zoom/tooltip, несколько gauges, локальный QR и настройку новых пользователей, Casdoor, MI/DB, сохранение позиций dashboard. Выполните независимый Trivy scan без .trivyignore.

```sh
IMAGE=voip-opensips-cp:9.3.6-v2-dual
id=$(docker create "$IMAGE")
docker cp "$id:/var/www/html/opensips-cp/web/common/vendor/d3-7.9.0.min.js" opensips-cp/web/common/vendor/
docker rm "$id"
python3 docs/tests/test_frontend.py --require-d3
docker run --rm --entrypoint dpkg-query "$IMAGE" -W > packages.txt
trivy image --scanners vuln --ignorefile /dev/null --format json -o trivy-report.json "$IMAGE"
```

Источники: https://packages.debian.org/trixie/php8.4 ; https://packages.debian.org/trixie/nginx ; https://github.com/d3/d3/blob/main/CHANGES.md ; https://security-tracker.debian.org/tracker/source-package/qrencode . SHA-512 D3 сверена по независимым публичным lock-файлам Debian и Apache SkyWalking.

# Asterisk 22.7.0 · PJSIP Realtime

Откройте **Новая версия → Asterisk** или `/cp-next/main.php?product=asterisk`.
Панель читает существующую БД MySQL/MariaDB. Миграций, записи в БД, команд AMI и перезагрузки Asterisk нет.

## Подключение

1. Проверьте соответствие семейств Realtime в `extconfig.conf` и источников в `sorcery.conf`.
   Для схемы с нестандартными именами нужны представления с приведёнными ниже именами и полями или адаптация запросов в `realtime.php`.
2. Выдайте отдельной учётной записи БД только SELECT на поля из таблицы ниже. Оставьте доступ к БД OpenSIPS без изменений.
3. Передайте переменные через окружение развертывания или закрытый файл окружения. Если Compose хранится отдельно, добавьте туда и сами имена переменных. Не коммитьте секреты.

| Переменная | Значение |
|---|---|
| ASTERISK_READERS | Логины панели через запятую, с учётом регистра. Пустое значение закрывает доступ всем, включая администраторов OpenSIPS. |
| ASTERISK_DB_HOST | Адрес сервера БД из контейнера |
| ASTERISK_DB_PORT | По умолчанию 3306 |
| ASTERISK_DB_NAME | Имя БД Realtime |
| ASTERISK_DB_USER | Пользователь только для чтения |
| ASTERISK_DB_PASSWORD | Пароль из хранилища секретов |
| ASTERISK_DB_SSL_CA | Путь в контейнере к читаемому файлу CA. Для TLS смонтируйте CA только для чтения и используйте DNS-имя из сертификата. Без параметра адаптер не требует TLS. |

4. Соберите новый образ по [инструкции проекта](../../../README.md), задайте его тег в OCP_IMAGE и пересоздайте сервис. Для образа из реестра выполните из корня проекта:

```sh
docker compose --env-file .env pull voip-opensips-cp
docker compose --env-file .env up -d --force-recreate voip-opensips-cp
```

5. Для проверки подключения из контейнера без вывода абонентов и паролей выполните:

```sh
docker exec -u www-data voip-opensips-cp php -r '
require "/var/www/voip-cp/integrations/asterisk/realtime.php";
try {
    $db = Voip\Asterisk\connect();
    $db->beginTransaction();
    $data = Voip\Asterisk\snapshot($db, time());
    $db->commit();
    foreach (["endpoints","aors","auths","contacts"] as $key) {
        printf("%s %d\n", $key, count((array) $data[$key]));
    }
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e)." ".$e->getCode()."\n");
    exit(1);
}'
```

## Схема чтения

Исходники версии 22.7.0 содержат [цепочку миграций Alembic](https://github.com/asterisk/asterisk/tree/22.7.0/contrib/ast-db-manage/config/versions).
[Первая миграция PJSIP](https://github.com/asterisk/asterisk/blob/22.7.0/contrib/ast-db-manage/config/versions/43956d550a44_add_tables_for_pjsip.py)
задаёт основные таблицы. Для контактов важны [reg_server](https://github.com/asterisk/asterisk/blob/22.7.0/contrib/ast-db-manage/config/versions/81b01a191a46_pjsip_add_contact_reg_server.py)
и [endpoint и expiration_time BIGINT](https://github.com/asterisk/asterisk/blob/22.7.0/contrib/ast-db-manage/config/versions/ef7efc2d3964_ps_contacts_add_endpoint_and_modify_.py).
Схему действующей базы можно сверить запросом ниже. Не запускайте миграции ради панели.

| Таблица | Выбираемые поля | Связь |
|---|---|---|
| ps_endpoints | id, context, transport, aors, auth, outbound_auth, allow, direct_media | aors, auth и outbound_auth содержат списки ID через запятую |
| ps_aors | id, contact, max_contacts, qualify_frequency | id из списка aors. contact задаёт постоянные адреса |
| ps_contacts | id, endpoint, uri, expiration_time, reg_server | Префикс id перед `;@` задаёт AOR. expiration_time в секундах Unix |
| ps_auths | id, auth_type | id из auth или outbound_auth. Поля паролей, хешей и токенов не читаются |

```sql
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('ps_endpoints','ps_aors','ps_contacts','ps_auths')
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

[Формат ID контактов](https://github.com/asterisk/asterisk/blob/22.7.0/res/res_pjsip/location.c) позволяет распознать общий AOR даже при пустом endpoint.
В браузер передаются только хост и порт SIP-адреса, без пользовательской части, параметров и заголовков.
Состояние endpoint определяется по всем его AOR. Приоритет имеют действующая регистрация, затем статический адрес, истёкший контакт, неизвестный срок и отсутствие контактов.
При смешанной конфигурации объект может находиться в pjsip.conf. Сверяйте предупреждения с [настройками Sorcery](https://docs.asterisk.org/Configuration/Channel-Drivers/SIP/Configuring-res_pjsip/Setting-up-PJSIP-Realtime/).
Регистрация не подтверждает доступность по OPTIONS. Статус каналов и вызовов здесь не отображается.

## Проверка и ограничения

- Снимок загружается при открытии и по кнопке «Обновить». Фильтрация и пагинация выполняются в браузере. Время снимка отображается в часовом поясе браузера.
- Снимок ограничен 5000 строками на каждую таблицу. При превышении показывается ошибка 413 без частичных итогов. Для большего объёма нужна серверная пагинация.
- 401 означает истёкшую сессию, 403 — отсутствие логина в ASTERISK_READERS. При 503 проверьте окружение PHP-FPM, TLS, наличие колонок и права SELECT. Используйте MySQL 8 или MariaDB 10.6+ с поддержкой ограничения времени запроса.
- Для локального теста без подключения к телефонии выполните `php tests/asterisk-realtime.php` из корня с PHP 8.4 и pdo_sqlite. Этот драйвер нужен только для теста.

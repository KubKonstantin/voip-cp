#!/usr/bin/env bash
# Run from the Docker host. Never copy a panel backup into a public repository.
set -euo pipefail
umask 077
container=voip-opensips-cp
code=$(cat <<'PHP'
function check($ok, $msg) {
    if (!$ok) { fwrite(STDERR,$msg."\n"); exit(1); }
}
function unpackJson($s, $assoc=true) {
    return json_decode($s,$assoc,512,JSON_THROW_ON_ERROR);
}
function packJson($data) {
    return json_encode($data,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
function fields($row) {
    $widgets=unpackJson($row['content'] ?? '{}');
    check(is_array($widgets),'Некорректный content');
    foreach ($widgets as $key=>$value) {
        $item=is_string($value)?unpackJson($value):$value;
        check(is_array($item) && isset($item['widget_type']),'Некорректная запись виджета');
        yield (string)$key=>$item;
    }
}
function describePanel($row) {
    printf("ID %s  %s\n",$row['id'],packJson($row['name']));
    foreach (fields($row) as $key=>$item) {
        $title=$item['widget_name'] ?? $item['widget_title'] ?? '';
        $pid=$item['panel_id'] ?? '';
        $wid=$item['widget_id'] ?? '';
        printf("  %s  %s  %s",packJson($key),packJson($item['widget_type']),packJson($title));
        if ((string)$pid!==(string)$row['id'] || (string)$wid!==$key)
            printf("  [ссылка в настройках %s / %s]",packJson($pid),packJson($wid));
        echo "\n";
    }
}
function trimmedPanel($row) {
    $targets=['dispatching_widget'=>[], 'rtpproxy_widget'=>[]];
    foreach (fields($row) as $key=>$item) {
        if (isset($targets[$item['widget_type']])) $targets[$item['widget_type']][]=$key;
    }
    foreach ($targets as $type=>$ids)
        check(count($ids)===1,"Ожидался один $type, найдено ".count($ids).". Изменения отменены.");
    $remove=array_merge(...array_values($targets));
    $content=unpackJson($row['content'],false);
    check(is_object($content),'Нестандартный формат content, остановка.');
    foreach ($remove as $key) unset($content->$key);
    $row['content']=packJson($content);
    if ($row['positions']!==null && $row['positions']!=='') {
        $positions=unpackJson($row['positions'],false);
        check(is_array($positions),'Нестандартный формат positions, остановка.');
        $row['positions']=packJson(array_values(array_filter($positions,
            static fn($p)=>!in_array($p->id ?? null,$remove,true))));
    }
    return $row;
}
try {
    $mode=$argv[1];
    check(getenv('MYSQL_DATABASE')==='ocp_main' && getenv('MYSQL_HOST') && getenv('MYSQL_USER'),
          'Ожидалась база панели ocp_main в MYSQL_DATABASE. Проверьте конфигурацию контейнера.');
    $port=getenv('MYSQL_PORT') ?: '3306';
    $db=new PDO('mysql:host='.getenv('MYSQL_HOST').';port='.$port.';dbname=ocp_main;charset=utf8mb4',
        getenv('MYSQL_USER'),getenv('MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $select='SELECT id,name,content,positions FROM ocp_main.ocp_dashboard';
    if ($mode==='list') {
        foreach ($db->query($select.' ORDER BY id') as $row) describePanel($row);
        exit;
    }
    if ($mode==='backup') {
        $stmt=$db->prepare($select.' WHERE id=?');
        $stmt->execute([$argv[2]]);
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        check($row,'Панель не найдена.');
        trimmedPanel($row);
        echo packJson($row)."\n";
        exit;
    }
    $original=unpackJson(stream_get_contents(STDIN));
    $after=trimmedPanel($original);
    if ($mode==='preview') {
        describePanel($original);
        echo "Будут удалены только Dispatching и RTPProxy. Останутся\n";
        describePanel($after);
        exit;
    }
    check(in_array($mode,['remove','restore'],true),'Неизвестный режим.');
    check((string)$original['id']===$argv[2],'ID не совпадает с резервной копией.');
    [$from,$to]=$mode==='remove'?[$original,$after]:[$after,$original];
    // Single guarded UPDATE. Reject concurrent edits, including position changes.
    $stmt=$db->prepare('UPDATE ocp_main.ocp_dashboard SET content=?, positions=? WHERE id=? AND BINARY content = BINARY ? AND BINARY positions <=> BINARY ? AND BINARY name <=> BINARY ?');
    $stmt->execute([$to['content'],$to['positions'],$from['id'],$from['content'],$from['positions'],$from['name']]);
    check($stmt->rowCount()===1,'Состояние панели изменилось. Ничего не перезаписано.');
    echo $mode==='remove'?"Виджеты удалены.\n":"Панель восстановлена.\n";
} catch (PDOException $e) {
    fwrite(STDERR,"Ошибка MySQL, SQLSTATE ".$e->getCode().". Проверьте подключение и права на ocp_main.ocp_dashboard.\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR,"Ошибка обработки данных панели. Проверьте формат JSON и параметры.\n");
    exit(1);
}
PHP
)
run_php() { docker exec -i "$container" php -r "$code" -- "$@"; }
mode=${1:-list}
if [[ $mode == list ]]; then run_php list </dev/null; exit; fi
id=${2:-}
if [[ ! $id =~ ^[1-9][0-9]*$ ]]; then echo "Нужен числовой ID панели." >&2; exit 1; fi
case "$mode" in
 remove)
    backup=$(mktemp "./ocp-dashboard-$id-XXXXXXXX.json")
    if ! run_php backup "$id" </dev/null >"$backup"; then rm -f -- "$backup"; exit 1; fi
    echo "Резервная копия на Docker-хосте $backup"
    run_php preview <"$backup"
    ;;
 restore)
    backup=${3:?Укажите путь к резервной копии}
    [[ -s $backup ]] || exit 1
    echo "Восстановление панели $id из $backup"
    ;;
 *) echo "Режимы list | remove ID | restore ID FILE" >&2; exit 1 ;;
esac
printf 'Для подтверждения введите %s %s\n' "$mode" "$id"
read -r answer
[[ $answer == "$mode $id" ]] || { echo "Отменено"; exit 1; }
run_php "$mode" "$id" <"$backup"

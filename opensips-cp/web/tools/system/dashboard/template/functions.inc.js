<script language="JavaScript">

// Gridster owns the saved positions. Reflow only the view, never the saved grid.
function addWidget(grid, content, sizeX, sizeY, col, row) {
  const shape = {size_x: sizeX, size_y: sizeY};
  if (!Number.isInteger(col) || !Number.isInteger(row) || col < 1 || row < 1 ||
      !grid.can_move_to(shape, col, row)) {
    // Invalid/overlapping positions and newly added widgets use the first free slot.
    col = row = null;
  }
  const card = grid.add_widget(content, sizeX, sizeY, col, row)[0];
  const source = document.getElementById(card.id + '_old');
  if (source) {
    card.append(...source.childNodes);
    source.remove();
  }
  return card;
}

function fitDashboard() {
  const list = gridster.$el[0];
  const cards = [...list.children].filter(card => card.classList.contains('gs-w'));
  // Standard cards share a width. Keep their saved reading order, but don't
  // carry empty half-card columns or staggered row starts into the viewer.
  if (cards.length && cards.every(card => +card.dataset.sizex === 2)) {
    const perRow = Math.min(4, cards.length, Math.max(1, Math.floor((list.clientWidth + 12) / 264)));
    cards.sort((a, b) => a.dataset.row - b.dataset.row || a.dataset.col - b.dataset.col);
    list.style.gridTemplateColumns = 'repeat(' + perRow + ', minmax(0, 1fr))';
    for (let i = 0; i < cards.length; i += perRow) {
      const row = cards.slice(i, i + perRow);
      const height = Math.max(...row.map(card => +card.dataset.sizey));
      row.forEach((card, j) => {
        card.style.order = i + j;
        card.style.gridColumn = 'auto';
        card.style.gridRow = 'auto / span ' + height;
      });
    }
    return;
  }

  // Custom layouts can contain wider charts and single-column counters.
  let columns = Math.max(2, Math.floor((list.clientWidth + 12) / 132));
  const rightEdge = Math.max(1, ...cards.map(card => +card.dataset.col + +card.dataset.sizex - 1));
  const wrap = rightEdge > columns;
  // Remove only wholly empty grid rows while viewing. Editing keeps the original gaps.
  const occupied = new Set();
  for (const {dataset} of cards) {
    for (let i = 0; i < +dataset.sizey; i++) occupied.add(+dataset.row + i);
  }
  const tracks = [...occupied].sort((a, b) => a - b);
  if (wrap && cards.every(card => +card.dataset.sizex % 2 === 0)) columns -= columns % 2;
  list.style.gridTemplateColumns = 'repeat(' + columns + ', minmax(0, 1fr))';
  for (const card of cards) {
    const {col, row, sizex, sizey} = card.dataset;
    // In a narrow frame the browser places cards in their saved reading order.
    card.style.order = (+row * gridster.cols + +col);
    card.style.gridColumn = (wrap ? 'auto' : col) + ' / span ' + Math.min(+sizex, columns);
    card.style.gridRow = (wrap ? 'auto' : tracks.indexOf(+row) + 1) + ' / span ' + sizey;
  }
}

function remove_content(id) {
  var content = document.getElementById(id);
  content.innerHTML = '';
}

function store_dashboard(arg) {
  const Http = new XMLHttpRequest();
  const url = 'store_dashboard.php';
  Http.open("POST", url);
  Http.setRequestHeader('Content-type', 'application/json');
  Http.send(JSON.stringify(arg));
  Http.onreadystatechange =(e) => {
  //console.log(Http.responseText);
  } 
}

function getChartHtml() {
  const Http = new XMLHttpRequest();
  //const url = 'dashboard3.php';
  Http.open("GET", url);
  Http.setRequestHeader('Content-type', 'text/html');
  Http.send(null);
  Http.onreadystatechange =(e) => {
  // console.log(Http.responseText);
  }
}
//box-shadow: -6px 0px 10px -5px rgba(0, 0, 0, 0.4);
function lockPanel() {
  if (gridster.drag_api.disabled) {
    const edit_btn = document.getElementById('panel_buttons');
    edit_btn.hidden = false;
    gridster.$wrapper.removeClass('view-mode');
    const btn = document.getElementById('lockButton');
    btn.style.content = "url('../../../images/dashboard/unlock.png')";
    //gridster.enable_resize();
    gridster.enable();
    gridster.recalculate_faux_grid();
    const menus = document.getElementsByClassName('dashboard_menu');
    for(const menu of menus) { //display menu in editing mode
      menu.style.display = 'block';
    }
    const editables = document.getElementsByClassName('dashboard_edit');
    for(const editable of editables) { //change shadow in editing mode
      editable.style['box-shadow'] = '-6px 0px 10px 0px rgba(0, 0, 0, 0.4)';
    }
    const editables_body = document.getElementsByClassName('dashboard_edit_body');
    for(const editable_body of editables_body) { //change widget body corners when menu is active
      editable_body.style['border-radius'] = '0px 0px 7px 7px';
    }
    const title_bars = document.getElementsByClassName('widget_title_bar');
    for(const title_bar of title_bars) { //change widget body corners when menu is active
      title_bar.style['border-radius'] = '0px 0px 1px 1px';
    }
  }
  else {
    const edit_btn = document.getElementById('panel_buttons');
    edit_btn.hidden = true;
    gridster.$wrapper.addClass('view-mode');
    fitDashboard();
    const btn = document.getElementById('lockButton');
    btn.style.content = "url('../../../images/dashboard/lock.png')";
    gridster.disable_resize();
    gridster.disable();
    const menus = document.getElementsByClassName('dashboard_menu');
    for(const menu of menus) {
      menu.style.display = 'none';
    }
    const editables = document.getElementsByClassName('dashboard_edit');
    for(const editable of editables) {
      editable.style['box-shadow'] = '0 0 5px rgb(0 0 0 / 30%)';
    }
    const editables_body = document.getElementsByClassName('dashboard_edit_body');
    for(const editable_body of editables_body) {
      editable_body.style['border-radius'] = '7px 7px 7px 7px';
    }
    const title_bars = document.getElementsByClassName('widget_title_bar');
    for(const title_bar of title_bars) { //change widget body corners when menu is active
      title_bar.style['border-radius'] = '7px 7px 1px 1px';
    }
  }
}


function show_widget(widget_path){
  url = "dashboard.import_details.php?widget_dir="+widget_path;

  var http = getHTTPObject();

  http.open("GET", url, false);
  http.onreadystatechange = handleHttpResponse(http);
  http.send(null);
  result = http.responseText;

  var body = document.body,
    html = document.documentElement;

  var height = Math.max( body.scrollHeight, body.offsetHeight, html.clientHeight, html.scrollHeight, html.offsetHeight );
  var width = Math.max( body.scrollWidth, body.offsetWidth, html.clientWidth, html.scrollwidth, html.offsetwidth );


  document.getElementById('overlay').style.height = height;
  document.getElementById('overlay').style.width = width;
  document.getElementById('overlay').style.display = 'block';
  document.getElementById('widget_overlay').innerHTML = result;
  centerMe('widget_overlay')
    document.getElementById('overlay').onclick = function () {closeOverlay();};
  document.getElementById('widget_overlay').style.display = 'block';
  window.location.hash = '#tab1';
  location.hash = "tab1";

}

function widgetError(id, reason) {
  refresh_widget_status(3, id);
  const card = document.getElementById(id);
  const message = document.createElement('div');
  message.className = 'widget-error';
  message.textContent = String(reason).replace(/^(MI [^:]+):\s+/, '$1\n');
  card.querySelector('.widget_body').hidden = true;
  card.append(message);
}

function refresh_widget_status(status, widget_id) {
  const card = document.getElementById(widget_id);
  const message = card?.querySelector('.widget-error');
  if (message) {
    message.remove();
    card.querySelector('.widget_body').hidden = false;
  }
  var status_indicator = document.getElementById(widget_id + "_status_indicator");
  status_indicator.className = "status-indicator status" + status;
}

async function fetch_widget_info(widget_type, cmd, params) {
  var url = "dashboard.info.php?widget_type="+widget_type+"&widget_command="+cmd;
  if (params != undefined && params.length != 0)
    url += "&"+params;
  let response = await fetch(url);
  if (response.status === 200) {
     let data = await response.json();
     return data;
  }
  return null;
}

function refresh_widget_json(id, render) {
  return refreshWidget(id, (element, text) => {
    const response = JSON.parse(text);
    if (!response || !('data' in response)) throw new Error('Invalid widget response');
    render(element, response.data);
    return response.status;
  });
}

function refresh_widget_html(id) {
  return refreshWidget(id, (element, text) => {
    if (!/^[0-3]\n/.test(text)) throw new Error('Invalid widget response');
    element.innerHTML = text.slice(2);
    return text[0];
  });
}

// HTML counters and D3 gauges share one in-flight request per card.
const loadingWidgets = new Set();
async function refreshWidget(id, render) {
  const element = document.getElementById(id)?.querySelector('.widget_body');
  if (!element || loadingWidgets.has(id)) return;
  loadingWidgets.add(id);
  element.setAttribute('aria-busy', 'true');
  try {
    const panel = element.closest('.dashboard-frame');
    const query = new URLSearchParams({id, panel_id: panel.dataset.panelId});
    const response = await fetch('dashboard.refresh.php?' + query);
    if (!response.ok) {
      const method = response.headers.get('X-Dashboard-Method');
      const prefix = method ? 'MI ' + method + ': ' : 'MI: ';
      if (response.status === 504) return widgetError(id, prefix + 'превышено время ожидания');
      if (response.headers.get('X-Dashboard-MI') === '-32601') {
        return widgetError(id, prefix + 'метод недоступен (−32601)');
      }
      if (response.status === 401) return widgetError(id, 'Сессия истекла. Войдите снова');
      if (response.status === 404) return widgetError(id, 'Виджет не найден на панели. Обновите страницу');
      return widgetError(id, prefix + 'ошибка обновления (HTTP ' + response.status + ')');
    }
    const text = await response.text();
    if (!text.trim()) return widgetError(id, 'Пустой ответ Dashboard');
    const status = render(element, text);
    refresh_widget_status(status, id);
  } catch {
    widgetError(id, 'Не удалось обновить данные');
  } finally {
    element.removeAttribute('aria-busy');
    loadingWidgets.delete(id);
  }
}

function centerMe(element) {
  //pass element name to be centered on screen
  var pWidth = window.innerWidth;
  var pTop =  window.scrollTop;
  var eWidth = document.getElementById(element).style.width
    var height = document.getElementById(element).style.height
    document.getElementById(element).style.top = '150px';
  //$(element).css('top',pTop+100+'px')
  document.getElementById(element).style.left = parseInt((pWidth / 2) - 170) + 'px';
}



function closeOverlay() {
  document.getElementById('overlay').style.display = 'none';
  document.getElementById('widget_overlay').style.display = 'none';
  document.getElementById('widget_overlay').innerHTML = '';
  location.hash = "";
}


function handleHttpResponse(http) {

  if (http.readyState == 4) {
    if(http.status==200) {
      ok = true;
      //return results;
    }

  }

}



function getHTTPObject() {

  var request = false;
  try {
    request = new XMLHttpRequest();
  } catch (trymicrosoft) {
    try {
      request = new ActiveXObject("Msxml2.XMLHTTP");
    } catch (othermicrosoft) {
      try {
        request = new ActiveXObject("Microsoft.XMLHTTP");
      } catch (failed) {
        request = false;
      }
    }
  }

  if (!request)
    alert("Error initializing XMLHttpRequest!");


  return request;
}

// vim:set sw=2 ts=2 et ft=php fdm=marker:
</script>

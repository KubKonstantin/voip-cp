#!/usr/bin/env python3
"""Offline browser regression: Chromium/Playwright, PHP CLI, Node.js.
D3 tests require the verified D3 bundle installed in web/common/vendor.
Use --require-d3 to fail rather than skip if the bundle is missing.
"""
import argparse, json, os, re, subprocess, tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT = Path(__file__).resolve().parents[2]
WEB = ROOT / 'opensips-cp/web'
parser=argparse.ArgumentParser(); parser.add_argument('--require-d3', action='store_true'); args=parser.parse_args()
fixtures = {
 'd3js.php': {'id':'single','stat':'calls','box_id_graph':'1','normal':'1','dashboard_active':'0','widget_chart_size':'24','refreshInterval':1000},
 'd3jsMultiple.php': {'id':'multi','stats':['calls','regs'],'boxes_list':[1,1],'normal':[0,0],'scale':2,'dashboard_active':'0','widget_chart_size':'24','refreshInterval':1000},
 'percent_d3js.php': {'gauge_id':'gaugea','gauge_value':40,'gauge_max':100,'warning':70,'critical':90,'refreshInterval':1000},
 'percent_shmemd3js.php': {'gauge_id':'gaugeb','gauge_value':50,'gauge_max':100,'warning':70,'critical':90,'max_ever':90,'refreshInterval':1000},
 'd3js_pie.php': {'ru_widget_id':'pie','pie_elements':{'total_subs':100,'reg_subs':50,'reg_contacts':75}},
 'bar_d3js.php': {},
}
chart_dir = WEB / 'common/charting'

def render(p, session):
    return subprocess.check_output(['php','-r','$_SESSION=json_decode($argv[1],true); $wi="bar"; require $argv[2];', json.dumps(session), str(p)],text=True)

def inline_scripts(html):
    return re.findall(r'<script(?:\s[^>]*)?>(.*?)</script>',html,re.S|re.I)

with tempfile.TemporaryDirectory() as td:
    tmp=Path(td)
    pages={name:render(chart_dir/name, session) for name,session in fixtures.items()}
    extra=WEB/'tools/system/dashboard/lib/bar_d3js.php'; pages['dashboard-bar']=render(extra,{})
    for i,(name,html) in enumerate(pages.items()):
        scripts='\n'.join(inline_scripts(html)); p=tmp/f'{i}.js';p.write_text(scripts)
        subprocess.run(['node','--check',str(p)],check=True)
    print('PASS: rendered JS syntax for all 7 chart templates')
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN','/usr/bin/chromium'),headless=True,args=['--no-sandbox'])
        page=browser.new_page(viewport={'width':1200,'height':1000});errors=[];external=[]
        page.on('pageerror',lambda e: errors.append(str(e)))
        def route(r):
            external.append(r.request.url);r.abort()
        page.route('**/*',route)
        page.set_content('<!doctype html><style>.gridster ul {list-style:none} .gridster li {background:#9df}</style><div class="gridster"><ul></ul></div>')
        page.add_style_tag(path=str(WEB/'tools/system/dashboard/css/jquery.gridster.min.css'))
        page.add_script_tag(path=str(WEB/'common/vendor/jquery-3.7.1.min.js'))
        page.add_script_tag(path=str(WEB/'tools/system/dashboard/jquery.gridster.min.js'))
        page.evaluate("""window.g=$('.gridster > ul').gridster({widget_base_dimensions:[87,40],widget_margins:[10,10],shift_widgets_up:false,shift_larger_widgets_down:false,resize:{enabled:true},serialize_params:function(w,p){return {id:w.attr('id'),col:p.col,row:p.row,size_x:p.size_x,size_y:p.size_y}}}).data('gridster');g.add_widget('<li id="first">one</li>',2,2,1,1);g.add_widget('<li id="second">two</li>',1,1,3,1);""")
        page.wait_for_function('window.g && g.get_num_widgets() === 2',timeout=5000)
        assert page.evaluate('jQuery.fn.jquery')=='3.7.1'
        assert page.evaluate('g.serialize().map(x=>x.id).sort()')==['first','second']
        page.evaluate('g.disable();g.disable_resize()');assert page.evaluate('g.drag_api.disabled')
        page.evaluate('g.enable()');assert not page.evaluate('g.drag_api.disabled')
        before=page.evaluate('g.serialize().find(x=>x.id==="first")')
        box=page.locator('#first').bounding_box(); page.mouse.move(box['x']+25,box['y']+20);page.mouse.down();page.mouse.move(box['x']+350,box['y']+180,steps=15);page.mouse.up();page.wait_for_timeout(500)
        after=page.evaluate('g.serialize().find(x=>x.id==="first")'); assert before != after, (before,after)
        assert not errors,errors;assert not external,external
        print('PASS: jQuery 3.7.1 + Gridster widget add/count/serialize/lock/unlock/drag in Chromium')
        if not (WEB/'common/vendor/d3-7.9.0.min.js').exists():
            if args.require_d3: raise AssertionError('D3 bundle missing')
            print('SKIP: D3 browser tests (verified bundle not available locally)')
        else:
            # Separate fixture responses are combined, so retain a single D3 script.
            page=browser.new_page(viewport={'width':1200,'height':1000})
            page.on('pageerror',lambda e: errors.append(str(e)))
            page.on('console',lambda msg: errors.append(msg.text) if msg.type=='error' else None)
            page.route('**/*',lambda r:(external.append(r.request.url),r.abort()))
            html=''.join(pages.values())
            page.set_content('<!doctype html>'+re.sub(r'<script[^>]*>.*?</script>','',html,flags=re.S|re.I))
            page.add_script_tag(path=str(WEB/'common/vendor/d3-7.9.0.min.js'))
            csv=(WEB/'common/charting/bar-demo.csv').read_text()
            page.evaluate("""(bar) => { window.refresh_widget_status=()=>{}; window.fetch=async (url) => { const name=String(url); if(name.includes('get_multiple_data.php')) return new Response('date,value,name\\n2026-01-01-00-00-00,1,calls\\n2026-01-01-00-01-00,4,calls\\n2026-01-01-00-00-00,2,regs\\n2026-01-01-00-01-00,8,regs'); if(name.includes('get_data.php')) return new Response('date,value\\n2026-01-01-00-00-00,1\\n2026-01-01-00-01-00,4\\n2026-01-01-00-02-00,6'); if(name.includes('dashboard.refresh.php')) return new Response(JSON.stringify({status:1,data:[50,100,90]})); if(name.includes('bar-demo.csv')) return new Response(bar); throw new Error('Unexpected request '+name); }; }""",csv)
            for html in pages.values():
                for script in inline_scripts(html): page.add_script_tag(content=script)
            page.wait_for_timeout(3000)
            assert page.evaluate('d3.version')=='7.9.0'
            for selector in ['#single svg','#multi svg','#gauge_gaugea svg','#gauge_gaugeb svg','#pie svg','#chart_bar svg','#bar_test svg']:
                assert page.locator(selector).count()==1, selector
            assert page.locator('#chart_bar rect').count()==10
            assert page.locator('#pie path').count()==2
            assert page.locator('#gauge_gaugea .needle').count()==1
            assert page.locator('#gauge_gaugeb .needle').count()==1
            assert not errors,errors;assert not external,external
            print('PASS: D3 7.9.0 line/multi-line/gauges/pie/bar, refresh, no external browser requests')
        browser.close()

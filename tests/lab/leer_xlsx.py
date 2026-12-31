"""Lee un .xlsx como lo haría Excel: texto, número o fecha según el tipo y el estilo de cada celda."""
import sys, json, zipfile, datetime, xml.dom.minidom as D
z = zipfile.ZipFile(sys.argv[1]); assert z.testzip() is None
for n in z.namelist(): D.parseString(z.read(n))
st = D.parseString(z.read('xl/styles.xml')); fechas = {f.getAttribute('numFmtId') for f in st.getElementsByTagName('numFmt')}
xf = [x.getAttribute('numFmtId') for x in st.getElementsByTagName('cellXfs')[0].getElementsByTagName('xf')]
h = D.parseString(z.read('xl/worksheets/sheet1.xml')); F = []
for r in h.getElementsByTagName('row'):
    f = []
    for c in r.getElementsByTagName('c'):
        if c.getAttribute('t') == 'inlineStr':
            t = c.getElementsByTagName('t')[0]; f.append(['texto', ''.join(x.data for x in t.childNodes)])
        else:
            v = float(c.getElementsByTagName('v')[0].firstChild.data)
            f.append(['fecha', (datetime.datetime(1899, 12, 30) + datetime.timedelta(seconds=round(v * 86400))).strftime('%Y-%m-%d %H:%M')] if xf[int(c.getAttribute('s') or 0)] in fechas else ['número', int(v) if v == int(v) else v])
    F.append(f)
print(json.dumps({'filas': F, 'formulas': len(h.getElementsByTagName('f'))}, ensure_ascii=False))

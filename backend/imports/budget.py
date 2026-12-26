import json
import re
import sys
import unicodedata
from decimal import Decimal, InvalidOperation, ROUND_HALF_UP

from documents import MAX_CELLS, grid, letters, load

ALIASES = {
    'description': 'descripcion|descripcion del rubro|descripcion de rubro|detalle|actividad|concepto|partida|rubro|nombre|trabajo|producto|material|insumo',
    'code': 'codigo|cod|item|numero|no|n|id|clave',
    'category': 'categoria|grupo|capitulo|etapa|fase|seccion',
    'unit': 'unidad|unidades|medida|unidad de medida|und|unid|u|um',
    'quantity': 'cantidad|cant|metrado|volumen|cantidad presupuestada|qty',
    'unitPrice': 'precio unitario|costo unitario|valor unitario|precio unit|p u|pu|v unitario|precio|p unit|v u|vu',
    'total': 'total|importe|subtotal|valor total|precio total|costo total|monto',
    'material': 'materiales|material|insumo|insumos|recurso',
}
UNITS = set('u un und unidad m m2 m3 kg g lb qq ton l lt gal saco h hr jornal dia mes punto viaje global'.split())
UNIT_MAP = dict(ml='m', pto='punto', ptos='punto', puntos='punto', unid='und', unidades='und',
                ud='und', glb='global', gl='global', mts='m', mtr='m', m2s='m2', m3s='m3')
CENT = Decimal('0.01')


def key(value):
    text = unicodedata.normalize('NFKD', str(value)).encode('ascii', 'ignore').decode().lower()
    return re.sub('[^a-z0-9]+', ' ', text).strip()


def number(value):
    text = re.sub(r'[$\s]|USD', '', value, flags=re.I)
    if ',' in text and '.' in text:
        text = text.replace(',' if text.rfind('.') > text.rfind(',') else '.', '')
    try:
        n = Decimal(text.replace(',', '.'))
        if n.is_finite() and abs(n) < 10**10:
            return n.quantize(Decimal('0.0001'), rounding=ROUND_HALF_UP)
    except InvalidOperation:
        pass
    return None


def money(value):
    return value.quantize(CENT, rounding=ROUND_HALF_UP)


def headers(row):
    names = {c: key(v) for c, v in row.items()}
    return {field: next((c for a in aliases.split('|') for c, v in names.items() if a == v), '')
            for field, aliases in ALIASES.items()}


def detect(book, options):
    candidates = []
    for name, rows in book.items():
        if options.get('sheet') and name != options['sheet']:
            continue
        for i, row in rows.items():
            if options.get('header') and str(i) != options['header']:
                continue
            cols = headers(row)
            if not cols['code']:
                cols['code'] = headers(rows.get(i + 1, {}))['code']
            score = sum(bool(cols[k]) for k in ['quantity', 'description', 'unit', 'unitPrice'])
            candidates.append((score, 'presup' in key(name), name, i, cols))
    if not candidates:
        raise ValueError('Sin encabezado en la hoja seleccionada')
    _, _, name, i, cols = max(candidates, key=lambda x: x[:2])
    for k in cols:
        if options.get(k):
            cols[k] = options[k].upper().strip('-')
    return name, i, cols


def parse_row(values, row, warnings):
    q, price, total = [number(values[k]) for k in ['quantity', 'unitPrice', 'total']]
    unit = key(values['unit']).replace(' ', '')
    unit = UNIT_MAP.get(unit, unit)
    if price is None and not values['unitPrice'] and q and total is not None:
        price = (total / q).quantize(Decimal('0.0001'), rounding=ROUND_HALF_UP)
    if not values['description'] or not q or q < 0 or price is None or price < 0 or unit not in UNITS:
        warnings.append(f'Fila {row} sin importar. Revisa descripción, unidad, cantidad y precio.')
        return
    if total is not None and abs(q * price - total) > CENT:
        warnings.append(f'Fila {row}. El importe difiere de cantidad por precio. Se usa el cálculo.')
    return dict(code=values['code'] or None, description=values['description'], unit=unit,
                quantity=float(q), unitPrice=float(price), total=float(money(q * price)),
                material=values['material'] or None, row=row, plan=[], planRow=None)


def budget(rows, header, cols, warnings):
    group = 'General'
    groups = {}
    for i, row in rows.items():
        if i <= header:
            continue
        v = {k: row.get(col, '') for k, col in cols.items()}
        label = key(v['description'])
        if label.startswith(('subtotal', 'total ', 'iva ', 'resumen ')) or label in ('total', 'iva'):
            continue
        if v['category']:
            group = v['category']
        if not (v['quantity'] or v['unitPrice'] or v['unit']):
            if label and not v['total']:
                group = v['description']
            continue
        if not v['quantity'] and not v['unitPrice'] and not v['code'] and key(v['description']).startswith(('arq ', 'reg prof ', 'ing ')):
            continue
        if not v['description'] and not v['quantity'] and number(v['unitPrice']) is None:
            continue
        if headers(row)['quantity'] and headers(row)['unit']:
            continue
        item = parse_row(v, i, warnings)
        if item:
            groups.setdefault(group, []).append(item)
    return [dict(name=g, items=items, subtotal=round(sum(x['total'] for x in items), 2))
            for g, items in groups.items()]


def periods(rows, i, row):
    labels = ' '.join(key(v) for r in range(i - 3, i+1) for v in rows.get(r, {}).values())
    month = re.compile(r'^(?:mes\s*)?(\d{1,2})$')
    months = {int(m[1]): col for col, value in row.items() if (m := month.match(key(value)))}
    if 1 in months and re.search(r'\b(?:mes|meses|mes\d+)\b', labels):
        return [months.get(n, '') for n in range(1, max(months)+1)]
    names = 'ene feb mar abr may jun jul ago sep oct nov dic'.split()
    cols = [c for c, value in row.items() if key(value).split(' ')[0][:3] in names]
    return cols if len(cols) >= 2 else []


def calendar(book, options):
    choices = []
    for name, rows in book.items():
        if options.get('schedule') and name != options['schedule']:
            continue
        for i, row in rows.items():
            if options.get('periodRow') and str(i) != options['periodRow']:
                continue
            columns = periods(rows, i, row)
            if options.get('firstMonth') and options.get('periodRow'):
                start = options['firstMonth'].upper()
                keys = [letters(n) for n in range(1, 703)]
                if start in keys:
                    n = keys.index(start)
                    columns = keys[n:n+min(int(options.get('months') or 12), 60)]
            if columns and len(columns) <= 60:
                score = sum(any(r.get(c) for c in columns) for j, r in rows.items() if j > i)
                choices.append((score, name, i, columns))
    return max(choices, default=(0, '', 0, []), key=lambda x: x[0])[1:]


def find_item(source, row, refs, items, desc):
    reference = re.fullmatch(r"'?"+re.escape(source)+r"'?!\$?[A-Z]+\$?(\d+)", refs, re.I)
    if reference:
        return next((x for x in items if x['row'] == int(reference[1])), None)
    matches = [x for x in items if key(x['description']) == key(desc)]
    if len(matches) != 1:
        matches = [x for x in (matches or items) if x['code'] and x['code'] in row]
    return matches[0] if len(matches) == 1 else None


def link_schedule(source, rows, links, period, columns, items, options, warnings):
    for i, row in rows.items():
        if i <= period or not any(row.get(c) for c in columns):
            continue
        fields = {c: v for c, v in row.items() if c not in columns}
        col = options.get('activity', '').upper() or max(fields, key=lambda c: len(fields[c]), default='')
        desc = fields.get(col, '')
        if not desc or key(desc).startswith(('inversion ', 'total', 'porcentaje', 'subtotal')):
            continue
        item = find_item(source, fields.values(), links.get(col+str(i), ''), items, desc)
        amounts = [number(row.get(c, '0')) for c in columns]
        if not item or item['plan'] or any(x is None or x < 0 for x in amounts):
            warnings.append(f'Cronograma, fila {i} sin vincular. Revisa {desc[:75]}.')
            continue
        item.update(planRow=i, plan=[float(x) for x in amounts])
        if abs(float(sum(amounts))-item['total']) > .011:
            warnings.append(f'Cronograma, fila {i}. El plan mensual no coincide con el rubro de la fila {item["row"]}.')


def material_links(book, sheet, items, warnings):
    codes = {}
    descriptions = {}
    for x in items:
        if x['code']:
            codes.setdefault(x['code'], []).append(x)
        descriptions.setdefault(key(x['description']), []).append(x)
    for name, rows in book.items():
        if name == sheet:
            continue
        mapping = None
        for i, row in rows.items():
            cols = headers(row)
            label = cols['material']
            parent = next((k for k, v in row.items() if key(v) in
                           ('codigo rubro', 'codigo de rubro', 'cod rubro', 'rubro', 'partida', 'actividad')), '')
            if parent and label:
                mapping = (parent, label, cols)
                continue
            if not mapping:
                continue
            parent, label, cols = mapping
            if not row.get(label):
                continue
            value = row.get(parent, '')
            matches = codes.get(value, []) or descriptions.get(key(value), [])
            if len(matches) != 1:
                warnings.append(f'{name}, fila {i}. Material sin rubro único, disponible en el original.')
                continue
            item = matches[0]
            fields = [row[label], row.get(cols['quantity'], ''), row.get(cols['unit'], ''), f'({name}, fila {i})']
            line = ' '.join(v for v in fields if v)
            detail = '\n'.join(filter(None, [item['material'], line]))
            if len(detail) > 4000:
                warnings.append(f'{name}, fila {i}. El detalle extenso se conserva en la hoja original.')
            else:
                item['material'] = detail


def document_table(rows):
    numeric = r'\d[\d.,]*'
    unit = r'(?:m[23²³]?|ml|u|unid|und|kg|lb|saco|pto|ptos|global|gal|l|ton|hora|dia|viaje)'
    table = [['Código', 'Descripción', 'Cantidad', 'Unidad', 'Precio unitario', 'Total']]
    for row in rows.values():
        text = ' '.join(row.values()).replace('$', '').strip()
        match = re.fullmatch(rf'(?:(\d+(?:\.\d+)*)\s+)?(.+?)\s+(?:({numeric})\s+({unit})|({unit})\s+({numeric}))\s+({numeric})(?:\s+({numeric}))?', text, re.I)
        if match:
            code, label, q1, u1, u2, q2, price, total = match.groups()
            table.append([code, label, q1 or q2, u1 or u2, price, total])
    return grid(table) if len(table) > 1 else {}


def preview(book, links, options):
    warnings = []
    for name, rows in book.items():
        broken = sum(v.startswith(('#REF!', '#DIV/0!', '#N/A', '#SIN_CÁLCULO', '#VALUE!'))
                     for row in rows.values() for v in row.values())
        if broken:
            warnings.append(f'{name} contiene {broken} celdas con errores o sin cálculo guardado.')
    if 'Documento' in book and not links:
        warnings.append('Lectura de documento. Puede faltar texto. Compara los rubros con todas las páginas antes de guardar.')
        detected = document_table(book['Documento'])
        if detected and not options.get('sheet'):
            book['Lectura sugerida'] = detected
            options['sheet'] = 'Lectura sugerida'
    sheet, header, cols = detect(book, options)
    categories = budget(book[sheet], header, cols, warnings)
    items = [item for cat in categories for item in cat['items']]
    material_links(book, sheet, items, warnings)
    schedule, period, columns = calendar(book, options)
    if schedule:
        link_schedule(sheet, book[schedule], links.get(schedule, {}), period, columns, items, options, warnings)
    matched = sum(bool(x['plan']) for x in items)
    if matched < len(items):
        warnings.append(f'{len(items)-matched} rubros sin cronograma. Verifica las hojas antes de confirmar.')
    total = round(sum(c['subtotal'] for c in categories), 2)
    full = float(money(sum((Decimal(str(x['quantity']))*Decimal(str(x['unitPrice'])) for x in items), Decimal(0))))
    if full != total:
        warnings.append(f'El total sin redondear por rubro es {full:.2f}. Se guardan cantidades y precios unitarios.')
    return dict(categories=categories, warnings=warnings[:100] + ([f'Otras {len(warnings)-100} observaciones.'] if len(warnings)>100 else []),
                summary=dict(categories=len(categories), items=len(items), total=total, matched=matched),
                mapping=dict(sheet=sheet, header=str(header), schedule=schedule,
                             periodRow=str(period or ''), **cols),
                sheets=[dict(name=name, count=len(rows), sample=[f'{i}   '+ '   '.join(f'{k} {v[:70]}' for k,v in list(row.items())[:12])
                        for i,row in list(rows.items())[:35]]) for name,rows in book.items()])


def receipt(rows):
    result = []
    for row in rows.values():
        text = ' '.join(row.values())
        if re.search(r'\b(total|subtotal|iva|pago|cambio|efectivo|descuento)\b', key(text)):
            continue
        match = re.fullmatch(r'(?:(\d+(?:[.,]\d+)?)\s*[xX]?\s+)?(.+?)\s+\$?([\d.,]+)(?:\s+\$?([\d.,]+))?', text)
        if match:
            qty, label, price, total = match.groups()
            if not qty and (tail := re.fullmatch(r'(.+?)\s+([\d.,]+)', label)):
                label, qty = tail.groups()
            if (number(qty or '1') or 0) > 0 and (number(price) or 0) > 0 and re.search('[a-z]', key(label)):
                result.append(dict(name=label[:120], quantity=float(number(qty or '1')), unitPrice=float(number(price))))
    return result[:100]


def main():
    if sys.platform == 'linux':
        import resource
        resource.setrlimit(resource.RLIMIT_AS, (270000000, 270000000))
        resource.setrlimit(resource.RLIMIT_CPU, (35, 35))
    path, ext, mode = sys.argv[1:4]
    options = json.load(sys.stdin)
    book, links = load(path, ext)
    if len(book) > 40 or sum(len(r) for rows in book.values() for r in rows.values()) > MAX_CELLS:
        raise ValueError()
    if mode == 'receipt':
        return dict(items=receipt(next(iter(book.values()))))
    if mode == 'sheet':
        rows = book[next(iter(book)) if options['sheet'] == '@first' else options['sheet']]
        offset = options['offset']
        return dict(sheets=list(book), count=len(rows), rows=[dict(row=i, cells=[dict(column=c, value=v)
                    for c,v in row.items()]) for i,row in list(rows.items())[offset:offset+50]])
    if options.get('text'):
        book['Corrección'] = grid(line.split('|') for line in options['text'].splitlines())
        options.update(sheet='Corrección', header='1')
    return preview(book, links, options)


if __name__ == '__main__':
    print(json.dumps(main(), allow_nan=False, ensure_ascii=False))

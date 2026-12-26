import csv
import io
import os
import posixpath
import re
import subprocess
from pathlib import Path
from xml.etree import ElementTree as ET
from zipfile import ZipFile

MAX_CELLS = 150000


def letters(index):
    result = ''
    while index:
        index, rem = divmod(index - 1, 26)
        result = chr(65 + rem) + result
    return result


def grid(rows):
    return {i: {letters(j): str(v).strip() for j, v in enumerate(row, 1)
                if v is not None and str(v).strip()} for i, row in enumerate(rows, 1)}


def xml(z, name):
    content = z.read(name)
    if b'<!DOCTYPE' in content:
        raise ValueError()
    return ET.fromstring(content)


def parse_sheet(root, strings):
    rows, formulas = {}, {}
    for row in root.findall('{*}sheetData/{*}row'):
        index = int(row.attrib['r'])
        values = {}
        for cell in row.findall('{*}c'):
            column = re.sub(r'\d+', '', cell.attrib['r'])
            value = cell.findtext('{*}v') or ''
            kind = cell.get('t')
            if kind == 's' and value:
                value = strings[int(value)]
            elif kind == 'inlineStr':
                value = ''.join(t.text or '' for t in cell.iterfind('.//{*}t'))
            formula = cell.find('{*}f')
            if formula is not None:
                formulas[column + str(index)] = formula.text or ''
                if not value and kind != 'str':
                    value = '#SIN_CÁLCULO'
            if value.strip():
                values[column] = value.strip()
        if values:
            rows[index] = values
    return rows, formulas


def excel(z):
    book, links = {}, {}
    rels = xml(z, 'xl/_rels/workbook.xml.rels')
    targets = {r.get('Id'): r.get('Target') for r in rels}
    strings = []
    if 'xl/sharedStrings.xml' in z.namelist():
        strings = [''.join(t.text or '' for t in s.iterfind('.//{*}t'))
                   for s in xml(z, 'xl/sharedStrings.xml')]
    for sheet in xml(z, 'xl/workbook.xml').findall('{*}sheets/{*}sheet'):
        name = sheet.attrib['name']
        rid = next(v for k, v in sheet.attrib.items() if k.endswith('}id'))
        path = posixpath.normpath(posixpath.join('xl', targets[rid])).lstrip('/')
        book[name], links[name] = parse_sheet(xml(z, path), strings)
    return book, links


def run(*args, data=None):
    return subprocess.run(args, input=data, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                          timeout=18, check=True, env={**os.environ, 'OMP_THREAD_LIMIT': '1'}).stdout


def ocr(image):
    return run('tesseract', 'stdin', 'stdout', '-l', 'spa+eng', '--psm', '6',
               '-c', 'preserve_interword_spaces=1', data=image).decode()


def document(path, ext):
    if ext != 'pdf':
        return ocr(Path(path).read_bytes())
    count = int(re.search(rb'Pages:\s*(\d+)', run('pdfinfo', path)).group(1))
    if count > 24:
        raise ValueError()
    pages = []
    for i in range(1, count + 1):
        page = ('-f', str(i), '-l', str(i))
        text = run('pdftotext', *page, '-layout', path, '-').decode()
        if len(re.findall(r'\d', text)) < 4:
            text = ocr(run('pdftoppm', *page, '-scale-to', '2300', '-singlefile', '-png', path))
        pages.append(text)
    return '\n'.join(pages)


def tabular(text):
    try:
        dialect = csv.Sniffer().sniff(text[:8192], delimiters=';|\t,')
        return grid(csv.reader(io.StringIO(text), dialect))
    except csv.Error:
        return grid(re.split(r'[;|\t]|\s{2,}', row.strip()) for row in text.splitlines())


def load(path, ext):
    if ext in ('xlsx', 'xlsm', 'ods', 'xlsb'):
        with ZipFile(path) as z:
            if len(z.infolist()) > 3000 or sum(f.file_size for f in z.infolist()) > 40000000:
                raise ValueError()
            if ext in ('xlsx', 'xlsm'):
                return excel(z)
    if ext in ('xls', 'xlsb', 'ods'):
        from python_calamine import CalamineWorkbook
        with open(path, 'rb') as stream:
            book = CalamineWorkbook.from_filelike(stream)
            return {name: grid(book.get_sheet_by_index(i).to_python(skip_empty_area=False))
                    for i, name in enumerate(book.sheet_names)}, {}
    if ext in ('csv', 'txt', 'tsv'):
        data = Path(path).read_bytes()
        try:
            text = data.decode('utf-8-sig')
        except UnicodeDecodeError:
            text = data.decode('cp1252')
        return {'Tabla': tabular(text)}, {}
    return {'Documento': grid(re.split(r'\s{2,}|\t', line.strip())
                             for line in document(path, ext).splitlines())}, {}

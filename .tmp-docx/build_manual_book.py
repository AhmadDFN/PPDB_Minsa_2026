from __future__ import annotations

import argparse
import json
import math
import re
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont
from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_ALIGN_VERTICAL, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK, WD_LINE_SPACING
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor


ROOT = Path(__file__).resolve().parents[1]
MANUAL_DIR = ROOT / "docs" / "manual-book"
ASSET_DIR = MANUAL_DIR / "assets"
WORK_DIR = ROOT / ".tmp-docx"
OUTPUT = MANUAL_DIR / "Buku-Panduan-Pengguna-PPDB-MINSATAMA.docx"

FONT = "Arial"
MONO = "Courier New"
BLACK = "000000"
NAVY = "17365D"
TEAL = "16736B"
PALE_BLUE = "EAF2F8"
PALE_GRAY = "F4F6F7"
MID_GRAY = "667085"
LIGHT_BORDER = "D9D9D9"

CHAPTERS = [
    {
        "file": "00-alur-sistem-dan-peran.md",
        "title": "1 Alur Sistem dan Pembagian Peran",
        "toc": "1  Alur Sistem dan Pembagian Peran",
        "skip_headings": 2,
        "diagram": "diagram-alur-sistem.png",
    },
    {
        "file": "01-panduan-pendaftar.md",
        "title": "2 Panduan Pendaftar dan Wali Murid",
        "toc": "2  Panduan Pendaftar dan Wali Murid",
        "skip_headings": 1,
        "diagram": "diagram-alur-pendaftar.png",
    },
    {
        "file": "02-panduan-admin.md",
        "title": "3 Panduan Panitia Verifikator",
        "toc": "3  Panduan Panitia Verifikator",
        "skip_headings": 1,
    },
    {
        "file": "03-panduan-superadmin.md",
        "title": "4 Panduan Superadmin",
        "toc": "4  Panduan Superadmin",
        "skip_headings": 1,
    },
    {
        "file": "04-akun-uji-manual.md",
        "title": "Lampiran A Akun Uji untuk Pengujian Manual",
        "toc": "Lampiran A  Akun Uji untuk Pengujian Manual",
        "skip_headings": 1,
        "internal": True,
    },
]


def set_run_font(run, name=FONT, size=None, color=BLACK, bold=None, italic=None):
    run.font.name = name
    run._element.get_or_add_rPr().rFonts.set(qn("w:ascii"), name)
    run._element.get_or_add_rPr().rFonts.set(qn("w:hAnsi"), name)
    run._element.get_or_add_rPr().rFonts.set(qn("w:eastAsia"), name)
    if size is not None:
        run.font.size = Pt(size)
    if color:
        run.font.color.rgb = RGBColor.from_string(color)
    if bold is not None:
        run.bold = bold
    if italic is not None:
        run.italic = italic


def set_cell_shading(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = tc_pr.find(qn("w:shd"))
    if shd is None:
        shd = OxmlElement("w:shd")
        tc_pr.append(shd)
    shd.set(qn("w:fill"), fill)


def set_cell_margins(cell, top=110, start=120, bottom=110, end=120):
    tc_pr = cell._tc.get_or_add_tcPr()
    tc_mar = tc_pr.first_child_found_in("w:tcMar")
    if tc_mar is None:
        tc_mar = OxmlElement("w:tcMar")
        tc_pr.append(tc_mar)
    for key, value in (("top", top), ("start", start), ("bottom", bottom), ("end", end)):
        node = tc_mar.find(qn(f"w:{key}"))
        if node is None:
            node = OxmlElement(f"w:{key}")
            tc_mar.append(node)
        node.set(qn("w:w"), str(value))
        node.set(qn("w:type"), "dxa")


def set_table_borders(table, color=LIGHT_BORDER, size="6"):
    tbl_pr = table._tbl.tblPr
    borders = tbl_pr.first_child_found_in("w:tblBorders")
    if borders is None:
        borders = OxmlElement("w:tblBorders")
        tbl_pr.append(borders)
    for edge in ("top", "left", "bottom", "right", "insideH", "insideV"):
        tag = borders.find(qn(f"w:{edge}"))
        if tag is None:
            tag = OxmlElement(f"w:{edge}")
            borders.append(tag)
        tag.set(qn("w:val"), "single")
        tag.set(qn("w:sz"), size)
        tag.set(qn("w:space"), "0")
        tag.set(qn("w:color"), color)


def set_repeat_table_header(row):
    tr_pr = row._tr.get_or_add_trPr()
    tbl_header = OxmlElement("w:tblHeader")
    tbl_header.set(qn("w:val"), "true")
    tr_pr.append(tbl_header)


def set_fixed_cell_width(cell, inches):
    tc_pr = cell._tc.get_or_add_tcPr()
    tc_w = tc_pr.find(qn("w:tcW"))
    if tc_w is None:
        tc_w = OxmlElement("w:tcW")
        tc_pr.append(tc_w)
    tc_w.set(qn("w:w"), str(int(inches * 1440)))
    tc_w.set(qn("w:type"), "dxa")


def set_keep_with_next(paragraph, value=True):
    paragraph.paragraph_format.keep_with_next = value


def add_page_number(paragraph):
    paragraph.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    run = paragraph.add_run()
    fld_char1 = OxmlElement("w:fldChar")
    fld_char1.set(qn("w:fldCharType"), "begin")
    instr = OxmlElement("w:instrText")
    instr.set(qn("xml:space"), "preserve")
    instr.text = " PAGE "
    fld_char2 = OxmlElement("w:fldChar")
    fld_char2.set(qn("w:fldCharType"), "end")
    run._r.extend([fld_char1, instr, fld_char2])
    set_run_font(run, size=9, color=MID_GRAY)


def set_alt_text(inline_shape, description):
    doc_pr = inline_shape._inline.docPr
    doc_pr.set("descr", description)
    doc_pr.set("title", description[:120])


def set_paragraph_shading(paragraph, fill):
    p_pr = paragraph._p.get_or_add_pPr()
    shd = p_pr.find(qn("w:shd"))
    if shd is None:
        shd = OxmlElement("w:shd")
        p_pr.append(shd)
    shd.set(qn("w:fill"), fill)


def configure_document(doc):
    section = doc.sections[0]
    section.page_width = Inches(8.5)
    section.page_height = Inches(11)
    section.top_margin = Inches(0.72)
    section.bottom_margin = Inches(0.68)
    section.left_margin = Inches(0.78)
    section.right_margin = Inches(0.72)
    section.header_distance = Inches(0.3)
    section.footer_distance = Inches(0.35)
    section.different_first_page_header_footer = True

    styles = doc.styles
    normal = styles["Normal"]
    normal.font.name = FONT
    normal._element.rPr.rFonts.set(qn("w:ascii"), FONT)
    normal._element.rPr.rFonts.set(qn("w:hAnsi"), FONT)
    normal.font.size = Pt(10.5)
    normal.font.color.rgb = RGBColor.from_string(BLACK)
    normal.paragraph_format.space_after = Pt(7)
    normal.paragraph_format.line_spacing = 1.15

    title = styles["Title"]
    title.font.name = FONT
    title._element.rPr.rFonts.set(qn("w:ascii"), FONT)
    title._element.rPr.rFonts.set(qn("w:hAnsi"), FONT)
    title.font.size = Pt(27)
    title.font.bold = True
    title.font.color.rgb = RGBColor.from_string(BLACK)
    title.paragraph_format.space_after = Pt(10)

    heading_specs = {
        "Heading 1": (22, 16, 8),
        "Heading 2": (15, 13, 5),
        "Heading 3": (12, 10, 4),
    }
    for name, (size, before, after) in heading_specs.items():
        style = styles[name]
        style.font.name = FONT
        style._element.rPr.rFonts.set(qn("w:ascii"), FONT)
        style._element.rPr.rFonts.set(qn("w:hAnsi"), FONT)
        style.font.size = Pt(size)
        style.font.bold = True
        style.font.color.rgb = RGBColor.from_string(BLACK)
        style.paragraph_format.space_before = Pt(before)
        style.paragraph_format.space_after = Pt(after)
        style.paragraph_format.keep_with_next = True

    caption = styles["Caption"]
    caption.font.name = FONT
    caption._element.rPr.rFonts.set(qn("w:ascii"), FONT)
    caption._element.rPr.rFonts.set(qn("w:hAnsi"), FONT)
    caption.font.size = Pt(8.5)
    caption.font.italic = False
    caption.font.color.rgb = RGBColor.from_string(MID_GRAY)
    caption.paragraph_format.space_before = Pt(3)
    caption.paragraph_format.space_after = Pt(9)
    caption.paragraph_format.keep_with_next = False

    for list_style in ("List Bullet", "List Number"):
        style = styles[list_style]
        style.font.name = FONT
        style._element.rPr.rFonts.set(qn("w:ascii"), FONT)
        style._element.rPr.rFonts.set(qn("w:hAnsi"), FONT)
        style.font.size = Pt(10.5)
        style.paragraph_format.space_after = Pt(3)
        style.paragraph_format.line_spacing = 1.12

    header = section.header
    header_p = header.paragraphs[0]
    header_p.alignment = WD_ALIGN_PARAGRAPH.LEFT
    run = header_p.add_run("BUKU PANDUAN PENGGUNA  |  PPDB MINSATAMA")
    set_run_font(run, size=8.5, color=MID_GRAY, bold=True)

    footer = section.footer
    table = footer.add_table(rows=1, cols=2, width=Inches(7.0))
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = False
    set_fixed_cell_width(table.cell(0, 0), 5.7)
    set_fixed_cell_width(table.cell(0, 1), 1.3)
    left = table.cell(0, 0).paragraphs[0]
    run = left.add_run("MIN 1 KOTA MADIUN")
    set_run_font(run, size=8.5, color=MID_GRAY, bold=True)
    add_page_number(table.cell(0, 1).paragraphs[0])
    for cell in table.rows[0].cells:
        set_cell_margins(cell, 0, 0, 0, 0)
    no_borders = table._tbl.tblPr.first_child_found_in("w:tblBorders")
    if no_borders is None:
        no_borders = OxmlElement("w:tblBorders")
        table._tbl.tblPr.append(no_borders)
    for edge in ("top", "left", "bottom", "right", "insideH", "insideV"):
        tag = OxmlElement(f"w:{edge}")
        tag.set(qn("w:val"), "nil")
        no_borders.append(tag)

    settings = doc.settings._element
    update_fields = settings.find(qn("w:updateFields"))
    if update_fields is None:
        update_fields = OxmlElement("w:updateFields")
        settings.append(update_fields)
    update_fields.set(qn("w:val"), "true")


def font(size, bold=False):
    path = Path("C:/Windows/Fonts/arialbd.ttf" if bold else "C:/Windows/Fonts/arial.ttf")
    return ImageFont.truetype(str(path), size=size)


def rounded_box(draw, xy, fill, outline=NAVY, radius=26, width=4):
    fill_color = fill if fill.startswith("#") else f"#{fill}"
    outline_color = outline if outline.startswith("#") else f"#{outline}"
    draw.rounded_rectangle(xy, radius=radius, fill=fill_color, outline=outline_color, width=width)


def wrap_text(draw, text, font_obj, max_width):
    words = text.split()
    lines = []
    current = ""
    for word in words:
        candidate = f"{current} {word}".strip()
        if draw.textbbox((0, 0), candidate, font=font_obj)[2] <= max_width:
            current = candidate
        else:
            if current:
                lines.append(current)
            current = word
    if current:
        lines.append(current)
    return lines


def draw_centered_text(draw, box, text, font_obj, fill=BLACK, line_gap=6):
    x1, y1, x2, y2 = box
    lines = wrap_text(draw, text, font_obj, x2 - x1 - 44)
    metrics = [draw.textbbox((0, 0), line, font=font_obj) for line in lines]
    heights = [m[3] - m[1] for m in metrics]
    total_h = sum(heights) + line_gap * max(0, len(lines) - 1)
    y = y1 + (y2 - y1 - total_h) / 2
    for line, metric, height in zip(lines, metrics, heights):
        width = metric[2] - metric[0]
        draw.text((x1 + (x2 - x1 - width) / 2, y), line, font=font_obj, fill=f"#{fill}")
        y += height + line_gap


def arrow(draw, start, end, color=TEAL, width=7):
    draw.line([start, end], fill=f"#{color}", width=width)
    angle = math.atan2(end[1] - start[1], end[0] - start[0])
    length = 24
    spread = 0.55
    p1 = (end[0] - length * math.cos(angle - spread), end[1] - length * math.sin(angle - spread))
    p2 = (end[0] - length * math.cos(angle + spread), end[1] - length * math.sin(angle + spread))
    draw.polygon([end, p1, p2], fill=f"#{color}")


def create_diagrams():
    WORK_DIR.mkdir(parents=True, exist_ok=True)
    body_font = font(34)
    small_font = font(29)
    label_font = font(30, bold=True)

    width, height = 1800, 2200
    img = Image.new("RGB", (width, height), "white")
    draw = ImageDraw.Draw(img)
    lanes = [(70, 540, "PENDAFTAR", "E7F4F1"), (665, 1135, "SISTEM", "EAF2F8"), (1260, 1730, "PANITIA", "F2EEF8")]
    for x1, x2, label, fill in lanes:
        draw.rounded_rectangle((x1, 45, x2, 2110), radius=28, fill=f"#{fill}", outline="#D9D9D9", width=3)
        draw.text((x1 + 30, 76), label, font=label_font, fill=f"#{NAVY}")

    nodes = [
        (0, 180, "Daftarkan NIK anak"),
        (1, 350, "Verifikasi OTP dan buat kata sandi"),
        (0, 520, "Isi formulir dan pilih program"),
        (0, 690, "Unggah berkas lalu kirim pendaftaran"),
        (1, 860, "Status SUBMITTED dan bukti pengiriman ber QR"),
        (2, 1030, "Periksa seluruh unggahan"),
        (2, 1210, "Semua berkas wajib disetujui"),
        (2, 1540, "Sahkan pendaftaran"),
        (1, 1710, "Terbitkan nomor YYNNNN"),
        (0, 1880, "Unduh bukti final bernomor dan ber QR"),
    ]
    boxes = {}
    for index, (lane, y, text) in enumerate(nodes):
        x1 = lanes[lane][0] + 28
        x2 = lanes[lane][1] - 28
        box = (x1, y, x2, y + 118)
        boxes[index] = box
        rounded_box(draw, box, "FFFFFF")
        draw_centered_text(draw, box, text, small_font)
    for i in range(5):
        arrow(draw, ((boxes[i][0] + boxes[i][2]) / 2, boxes[i][3]), ((boxes[i + 1][0] + boxes[i + 1][2]) / 2, boxes[i + 1][1]))
    arrow(draw, ((boxes[5][0] + boxes[5][2]) / 2, boxes[5][3]), ((boxes[6][0] + boxes[6][2]) / 2, boxes[6][1]))
    arrow(draw, ((boxes[6][0] + boxes[6][2]) / 2, boxes[6][3]), ((boxes[7][0] + boxes[7][2]) / 2, boxes[7][1]))
    arrow(draw, ((boxes[7][0] + boxes[7][2]) / 2, boxes[7][3]), ((boxes[8][0] + boxes[8][2]) / 2, boxes[8][1]))
    arrow(draw, ((boxes[8][0] + boxes[8][2]) / 2, boxes[8][3]), ((boxes[9][0] + boxes[9][2]) / 2, boxes[9][1]))

    revise_box = (705, 1370, 1095, 1488)
    rounded_box(draw, revise_box, "FFF4E5", outline="A76500")
    draw_centered_text(draw, revise_box, "Belum  catatan revisi kepada wali", small_font, fill="7A4A00")
    arrow(draw, (boxes[6][0], (boxes[6][1] + boxes[6][3]) / 2), (revise_box[2], (revise_box[1] + revise_box[3]) / 2), color="A76500")
    arrow(draw, (revise_box[0], (revise_box[1] + revise_box[3]) / 2), (lanes[0][1] - 55, 760), color="A76500")
    draw.text((1290, 1498), "YA", font=label_font, fill=f"#{TEAL}")
    draw.text((1005, 1326), "BELUM", font=label_font, fill="#A76500")
    img.save(WORK_DIR / "diagram-alur-sistem.png", quality=95)

    width, height = 1800, 1700
    img = Image.new("RGB", (width, height), "white")
    draw = ImageDraw.Draw(img)
    steps = [
        "Daftar akun dengan NIK anak",
        "Verifikasi OTP dan masuk",
        "Isi biodata alamat keluarga dan pendidikan",
        "Pilih program dan unggah dokumen",
        "Tinjau setujui lalu kirim",
        "Unduh bukti pengiriman",
        "Pantau catatan dan perbaiki berkas bila diminta",
        "Setelah disahkan unduh bukti final",
    ]
    colors = ["EAF2F8", "E7F4F1"]
    y = 90
    prev = None
    for i, text in enumerate(steps, start=1):
        box = (240, y, 1560, y + 150)
        rounded_box(draw, box, colors[i % 2])
        badge = (270, y + 35, 350, y + 115)
        draw.ellipse(badge, fill=f"#{TEAL}")
        badge_text = str(i)
        bbox = draw.textbbox((0, 0), badge_text, font=label_font)
        draw.text((310 - (bbox[2] - bbox[0]) / 2, y + 49), badge_text, font=label_font, fill="white")
        draw_centered_text(draw, (375, y, 1530, y + 150), text, body_font)
        if prev is not None:
            arrow(draw, (900, prev[3]), (900, y), width=6)
        prev = box
        y += 195
    img.save(WORK_DIR / "diagram-alur-pendaftar.png", quality=95)


def add_rich_text(paragraph, text):
    text = text.replace("–", "-").replace("—", "-").replace("×", "x")
    token_re = re.compile(r"(\*\*.*?\*\*|`[^`]+`|\[[^\]]+\]\([^)]+\)|\*[^*]+\*)")
    pos = 0
    for match in token_re.finditer(text):
        if match.start() > pos:
            set_run_font(paragraph.add_run(text[pos : match.start()]))
        token = match.group(0)
        if token.startswith("**"):
            set_run_font(paragraph.add_run(token[2:-2]), bold=True)
        elif token.startswith("`"):
            set_run_font(paragraph.add_run(token[1:-1]), name=MONO, size=9.5, color=NAVY)
        elif token.startswith("["):
            label = token[1 : token.index("]")]
            set_run_font(paragraph.add_run(label), color=NAVY, bold=True)
        elif token.startswith("*"):
            set_run_font(paragraph.add_run(token[1:-1]), italic=True)
        pos = match.end()
    if pos < len(text):
        set_run_font(paragraph.add_run(text[pos:]))
    return paragraph


def add_body_paragraph(doc, text, style=None):
    paragraph = doc.add_paragraph(style=style)
    add_rich_text(paragraph, text)
    return paragraph


def add_warning_paragraph(doc, text):
    paragraph = doc.add_paragraph()
    run = paragraph.add_run(text.replace("–", "-").replace("—", "-"))
    set_run_font(run, bold=True, color="8A2B1D")
    paragraph.paragraph_format.space_before = Pt(6)
    paragraph.paragraph_format.space_after = Pt(6)
    return paragraph


def add_code_block(doc, lines):
    paragraph = doc.add_paragraph()
    paragraph.paragraph_format.left_indent = Inches(0.25)
    paragraph.paragraph_format.right_indent = Inches(0.15)
    paragraph.paragraph_format.space_before = Pt(4)
    paragraph.paragraph_format.space_after = Pt(9)
    paragraph.paragraph_format.line_spacing = 1.0
    set_paragraph_shading(paragraph, PALE_GRAY)
    for idx, line in enumerate(lines):
        run = paragraph.add_run(line)
        set_run_font(run, name=MONO, size=8.7, color=BLACK)
        if idx < len(lines) - 1:
            run.add_break()
    return paragraph


def add_markdown_table(doc, rows):
    if len(rows) < 2:
        return
    header = [cell.strip() for cell in rows[0].strip().strip("|").split("|")]
    body = []
    for line in rows[2:]:
        body.append([cell.strip() for cell in line.strip().strip("|").split("|")])
    table = doc.add_table(rows=1, cols=len(header))
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = True
    set_table_borders(table)
    set_repeat_table_header(table.rows[0])
    for idx, value in enumerate(header):
        cell = table.rows[0].cells[idx]
        set_cell_shading(cell, NAVY)
        set_cell_margins(cell)
        cell.vertical_alignment = WD_ALIGN_VERTICAL.CENTER
        p = cell.paragraphs[0]
        p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        add_rich_text(p, value)
        for run in p.runs:
            set_run_font(run, size=9, color="FFFFFF", bold=True)
    for row_index, values in enumerate(body):
        cells = table.add_row().cells
        if row_index % 2 == 1:
            for cell in cells:
                set_cell_shading(cell, PALE_BLUE)
        for idx, cell in enumerate(cells):
            set_cell_margins(cell)
            cell.vertical_alignment = WD_ALIGN_VERTICAL.CENTER
            p = cell.paragraphs[0]
            p.alignment = WD_ALIGN_PARAGRAPH.LEFT
            add_rich_text(p, values[idx] if idx < len(values) else "")
            for run in p.runs:
                if run.font.size is None:
                    run.font.size = Pt(9)
    doc.add_paragraph().paragraph_format.space_after = Pt(2)


def image_dimensions(path, max_width=6.65, max_height=7.55):
    with Image.open(path) as image:
        width_px, height_px = image.size
    ratio = width_px / height_px
    width = max_width
    height = width / ratio
    if height > max_height:
        height = max_height
        width = height * ratio
    return width, height


def add_figure(doc, path, alt, number, max_height=7.55):
    path = Path(path)
    width, height = image_dimensions(path, max_height=max_height)
    image_p = doc.add_paragraph()
    image_p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    image_p.paragraph_format.space_before = Pt(5)
    image_p.paragraph_format.space_after = Pt(0)
    image_p.paragraph_format.keep_with_next = True
    shape = image_p.add_run().add_picture(str(path), width=Inches(width), height=Inches(height))
    set_alt_text(shape, alt)
    caption = doc.add_paragraph(style="Caption")
    caption.alignment = WD_ALIGN_PARAGRAPH.CENTER
    add_rich_text(caption, f"Gambar {number}. {alt}")
    return number + 1


def add_chapter_heading(doc, title, internal=False):
    doc.add_page_break()
    p = doc.add_paragraph(style="Heading 1")
    p.paragraph_format.space_before = Pt(0)
    p.paragraph_format.space_after = Pt(7)
    add_rich_text(p, title)
    if internal:
        marker = doc.add_paragraph()
        marker.paragraph_format.space_after = Pt(10)
        run = marker.add_run("LAMPIRAN INTERNAL UNTUK LINGKUNGAN LOKAL DAN TESTING")
        set_run_font(run, size=9.5, color="8A2B1D", bold=True)


def parse_markdown(doc, chapter, figure_number):
    source = MANUAL_DIR / chapter["file"]
    lines = source.read_text(encoding="utf-8").splitlines()
    heading_skip = chapter.get("skip_headings", 0)
    skipped = 0
    index = 0
    paragraph_buffer = []
    in_code = False
    code_lines = []
    diagram_used = False

    def flush_paragraph():
        nonlocal paragraph_buffer
        if paragraph_buffer:
            text = " ".join(line.strip() for line in paragraph_buffer).strip()
            if text and not (re.fullmatch(r"\[[^\]]+\]\([^)]*\.md\)", text)):
                if text == "PERINGATAN KEAMANAN":
                    add_warning_paragraph(doc, text)
                else:
                    add_body_paragraph(doc, text)
            paragraph_buffer = []

    while index < len(lines):
        line = lines[index]
        stripped = line.strip()

        if stripped.startswith("```"):
            flush_paragraph()
            if in_code:
                if code_lines and code_lines[0].strip().startswith("flowchart"):
                    diagram_path = WORK_DIR / chapter["diagram"]
                    alt = "Diagram alur sistem dari pendaftaran hingga pengesahan" if "sistem" in chapter["diagram"] else "Diagram alur pendaftar dan wali murid"
                    figure_number = add_figure(doc, diagram_path, alt, figure_number, max_height=6.8)
                    diagram_used = True
                else:
                    add_code_block(doc, code_lines)
                code_lines = []
                in_code = False
            else:
                in_code = True
            index += 1
            continue
        if in_code:
            code_lines.append(line)
            index += 1
            continue
        if not stripped:
            flush_paragraph()
            index += 1
            continue
        if stripped.startswith("#"):
            flush_paragraph()
            level = len(stripped) - len(stripped.lstrip("#"))
            text = stripped[level:].strip()
            if skipped < heading_skip:
                skipped += 1
            else:
                word_level = min(3, level - 1 if chapter["file"].startswith("00") else level)
                word_level = max(2, word_level)
                p = doc.add_paragraph(style=f"Heading {word_level}")
                add_rich_text(p, text)
            index += 1
            continue
        if stripped.startswith("|"):
            flush_paragraph()
            table_lines = []
            while index < len(lines) and lines[index].strip().startswith("|"):
                table_lines.append(lines[index].strip())
                index += 1
            add_markdown_table(doc, table_lines)
            continue
        image_match = re.fullmatch(r"!\[([^\]]*)\]\(([^)]+)\)", stripped)
        if image_match:
            flush_paragraph()
            alt, rel_path = image_match.groups()
            image_path = (MANUAL_DIR / rel_path).resolve()
            figure_number = add_figure(doc, image_path, alt, figure_number)
            index += 1
            continue
        number_match = re.match(r"^(\d+)\.\s+(.*)$", stripped)
        bullet_match = re.match(r"^-\s+(.*)$", stripped)
        if number_match:
            flush_paragraph()
            p = doc.add_paragraph(style="List Number")
            add_rich_text(p, number_match.group(2))
            index += 1
            continue
        if bullet_match:
            flush_paragraph()
            p = doc.add_paragraph(style="List Bullet")
            add_rich_text(p, bullet_match.group(1))
            index += 1
            continue
        if stripped.startswith("PERINGATAN:"):
            flush_paragraph()
            add_warning_paragraph(doc, stripped)
            index += 1
            continue
        paragraph_buffer.append(stripped)
        index += 1
    flush_paragraph()
    if chapter.get("diagram") and not diagram_used:
        raise RuntimeError(f"Diagram tidak ditemukan dalam {source.name}")
    return figure_number


def add_cover(doc):
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_before = Pt(28)
    run = p.add_run("MIN 1 KOTA MADIUN")
    set_run_font(run, size=12, color=TEAL, bold=True)

    p = doc.add_paragraph(style="Title")
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_before = Pt(18)
    p.add_run("Buku Panduan Pengguna\nSistem PPDB MINSATAMA")
    for run in p.runs:
        set_run_font(run, size=27, bold=True)

    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_after = Pt(14)
    run = p.add_run("Pendaftar dan Wali Murid  |  Panitia Verifikator  |  Superadmin")
    set_run_font(run, size=11.5, color=MID_GRAY)

    cover_image = ASSET_DIR / "01-user" / "01-beranda.png"
    width, height = image_dimensions(cover_image, max_width=5.35, max_height=4.1)
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_after = Pt(14)
    shape = p.add_run().add_picture(str(cover_image), width=Inches(width), height=Inches(height))
    set_alt_text(shape, "Beranda aplikasi PPDB MIN 1 Kota Madiun")

    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_before = Pt(8)
    for text, size, bold, color in [
        ("Tahun Pelajaran 2026 2027", 11.5, True, BLACK),
        ("Versi 1.0  |  30 November 2026", 9.5, False, MID_GRAY),
    ]:
        run = p.add_run(text)
        set_run_font(run, size=size, color=color, bold=bold)
        run.add_break()


def add_front_matter(doc, toc_pages):
    doc.add_page_break()
    p = doc.add_paragraph(style="Heading 1")
    p.paragraph_format.space_before = Pt(0)
    add_rich_text(p, "Tentang Buku Panduan")
    add_body_paragraph(
        doc,
        "Buku ini menyatukan panduan penggunaan aplikasi PPDB MIN 1 Kota Madiun untuk pendaftar dan wali murid, panitia verifikator, serta superadmin. Ikuti bagian sesuai peran dan gunakan tangkapan layar sebagai penunjuk letak menu serta tindakan di aplikasi.",
    )
    add_body_paragraph(
        doc,
        "Gambar menggunakan data latihan dari lingkungan lokal. Jadwal, persyaratan, dan informasi layanan yang berlaku harus mengikuti periode aktif pada portal resmi madrasah. Sistem mendukung administrasi sampai proses wawancara dan tidak menetapkan kelulusan, perankingan, penolakan, atau daftar ulang.",
    )
    p = doc.add_paragraph()
    add_rich_text(p, "Jam layanan PTSP pada hari kerja adalah ")
    set_run_font(p.add_run("07.00 - 15.00 WIB"), bold=True)
    add_rich_text(p, ".")

    h = doc.add_paragraph(style="Heading 2")
    add_rich_text(h, "Jalur Membaca yang Disarankan")
    rows = [
        ["Pembaca", "Bagian utama", "Tujuan"],
        ["Pendaftar dan wali murid", "Bagian 1 dan 2", "Membuat akun, mengisi formulir, mengunggah berkas, dan mengunduh bukti"],
        ["Panitia verifikator", "Bagian 1 dan 3", "Memeriksa data, menangani revisi, dan menerbitkan nomor pendaftaran"],
        ["Superadmin", "Bagian 1 dan 4", "Mengatur periode, akun, izin, laporan, dan audit"],
        ["Tim pengujian lokal", "Lampiran A", "Menyiapkan akun dummy dan menjalankan alur uji manual"],
    ]
    markdown_rows = ["| " + " | ".join(row) + " |" for row in rows]
    markdown_rows.insert(1, "|---|---|---|")
    add_markdown_table(doc, markdown_rows)

    doc.add_page_break()
    p = doc.add_paragraph(style="Heading 1")
    p.paragraph_format.space_before = Pt(0)
    add_rich_text(p, "Daftar Isi")
    intro = doc.add_paragraph()
    intro.paragraph_format.space_after = Pt(12)
    run = intro.add_run("Nomor halaman mengacu pada susunan cetak buku ini.")
    set_run_font(run, size=9.5, color=MID_GRAY, italic=True)

    entries = [
        ("Tentang Buku Panduan", toc_pages.get("Tentang Buku Panduan", "")),
        *[(chapter["toc"], toc_pages.get(chapter["title"], "")) for chapter in CHAPTERS],
    ]
    for idx, (label, page) in enumerate(entries):
        p = doc.add_paragraph()
        p.paragraph_format.space_after = Pt(8 if idx else 10)
        tabs = p.paragraph_format.tab_stops
        tabs.add_tab_stop(Inches(6.25), alignment=2, leader=1)
        run = p.add_run(label)
        set_run_font(run, size=10.5, bold=idx in (1, 2, 3, 4, 5))
        p.add_run("\t")
        page_run = p.add_run(str(page) if page else "")
        set_run_font(page_run, size=10.5, bold=True, color=NAVY)

    h = doc.add_paragraph(style="Heading 2")
    add_rich_text(h, "Petunjuk Simbol dan Istilah")
    terms = [
        ("DRAFT", "Formulir masih berupa draf dan belum dikirim."),
        ("SUBMITTED", "Wali sudah mengirim pendaftaran untuk diperiksa panitia."),
        ("YYNNNN", "Nomor resmi enam digit setelah pengesahan berkas."),
        ("QR", "Kode pada bukti pengiriman atau bukti final untuk membuka halaman verifikasi."),
    ]
    for term, meaning in terms:
        p = doc.add_paragraph()
        set_run_font(p.add_run(f"{term}  "), bold=True, color=NAVY)
        add_rich_text(p, meaning)


def build(toc_pages):
    create_diagrams()
    doc = Document()
    configure_document(doc)
    doc.core_properties.title = "Buku Panduan Pengguna Sistem PPDB MINSATAMA"
    doc.core_properties.subject = "Panduan pendaftar, panitia verifikator, superadmin, dan pengujian lokal"
    doc.core_properties.author = "MIN 1 Kota Madiun"
    add_cover(doc)
    add_front_matter(doc, toc_pages)

    figure_number = 1
    for chapter in CHAPTERS:
        if not (MANUAL_DIR / chapter["file"]).exists():
            raise FileNotFoundError(MANUAL_DIR / chapter["file"])
        add_chapter_heading(doc, chapter["title"], chapter.get("internal", False))
        figure_number = parse_markdown(doc, chapter, figure_number)

    doc.save(OUTPUT)
    print(OUTPUT)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--toc-map", type=Path)
    args = parser.parse_args()
    toc_pages = {}
    if args.toc_map and args.toc_map.exists():
        toc_pages = json.loads(args.toc_map.read_text(encoding="utf-8"))
    build(toc_pages)

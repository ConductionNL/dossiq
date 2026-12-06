#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction B.V.
# SPDX-License-Identifier: EUPL-1.2
#
# Writes the designed Word documents the demo movies open in the office
# editor, as .docx files built from real paragraph, table and list styles
# (no text boxes), on A4, so Euro-Office and LibreOffice render and edit
# them cleanly:
#
#   lib/Settings/packages/beleidsnota/documents/Nota.docx
#       the starting document of the beleidsnota package's Nota type
#   lib/Settings/packages/besluitvorming/documents/Collegeadvies.docx
#       the starting document of the College-besluit Collegeadvies type
#   lib/Settings/example-sets/voorbeeldzaken/Nota hoofdlijnen Wdto v3.docx
#       the ministry example set's nota, with its three review comments
#   lib/Settings/example-sets/frankendesk/Policy brief.docx
#       the English starting document of the La Frankendesk set's policy
#       brief, for the Joint Office for Shared Workplaces
#
# A starting document is copied onto the case as it is (StartingDocuments
# ::file); nothing fills it. The tinted fields are placeholders the writer
# types over.
#
# The Nota uses the Rijkshuisstijl colours, type scale and spacing of
# thematiq's rijkshuisstijl token set only: lintblauw #154273, cool-grey ink
# and hairlines. The Rijkslogo, the lint and the RijksoverheidSans font are
# reserved for central government and are not used; the ministry is a text
# mark.
#
# The Collegeadvies uses thematiq's zuiddrecht token set: interactive blue
# #3669A5 with its light step, the red accent, the "drie banen" stripe
# (red, blue, red in 6 : 3 : 1). Its logo is thematiq's
# img/logos/zuiddrecht.svg (EUPL-1.2), rendered to assets/zuiddrecht-logo.png.
#
# The Policy brief uses thematiq's frankendesk token set as design-system
# screens-src/frankendesk/tokens/frankendesk-v2.css records it: bleu France
# #000091 for the mark, the kicker, the numbers and the panel edge, the soft
# blue #E3E3FD for the fields and the panel, ink #161616 for the headings, the
# hairline #DDDDDD, and the tricolore seam (bleu France, the hairline grey,
# rouge Marianne in three equal parts) as the one red on the page. Its mark
# is the La Frankendesk emblem (design-system screens-src/frankendesk/logos/
# emblem.svg, Conduction-made, EUPL-1.2) rendered to
# assets/frankendesk-emblem.png. Everything on it is English.
#
# The type is Open Sans, not the token sets' Fira Sans: the documents open in
# Euro-Office (ghcr.io/euro-office/documentserver), which ships Open Sans,
# Liberation, DejaVu, Carlito and Ubuntu but no Fira Sans, substitutes an
# unknown face with Liberation Sans and ignores fonts embedded in the docx
# (both measured on v9.3.8 through its converter). Open Sans is the open
# humanist face it has that stands closest to Fira Sans.
#
#   python3 scripts/packages/build-documents.py          # writes all three
#   python3 scripts/packages/build-documents.py nota     # one of nota, collegeadvies, wdto, policy-brief
#
# Needs python-docx 1.2 or later (pip install python-docx).
import sys
from pathlib import Path

from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

ROOT = Path(__file__).resolve().parents[2]
SETTINGS = ROOT / 'lib' / 'Settings'
ASSETS = Path(__file__).resolve().parent / 'assets'

FONT = 'Open Sans'

# thematiq css/tokens/rijkshuisstijl.css
RIJKS = {
    'primary': '154273',        # --nldesign-color-primary (lintblauw)
    'primary_hover': '162F50',  # --nldesign-color-primary-hover
    'primary_light': 'E8F0F8',  # --nldesign-color-primary-light
    'ink': '0F172A',            # --nldesign-color-text (cool-grey.900)
    'muted': '334155',          # --nldesign-color-text-muted (cool-grey.700)
    'hairline': 'CBD5E1',       # --nldesign-color-border (cool-grey.300)
    'border_dark': '64748B',    # --nldesign-color-border-dark
    'accent': '01689B',         # --nldesign-color-link (donkerblauw)
}

# thematiq css/tokens/zuiddrecht.css
ZUIDDRECHT = {
    'primary': '3669A5',        # --nldesign-color-primary
    'primary_hover': '234A78',  # --nldesign-color-primary-hover
    'primary_light': 'EAF0F7',  # --nldesign-color-primary-light
    'ink': '1B1C1D',            # the set's ink
    'muted': '5E6168',          # --nldesign-color-text-muted
    'hairline': 'E4E6EA',       # --nldesign-color-border
    'border_dark': '828A95',    # --nldesign-color-border-dark
    'accent': 'CC0000',         # --nldesign-color-error / brand stripe red
}

# thematiq css/tokens/frankendesk.css, as design-system frankendesk-v2.css records it
FRANKENDESK = {
    'primary': '000091',        # --fd-blue (bleu France): the mark, kicker, numbers, panel edge
    'primary_hover': '1212FF',  # --fd-blue-hover
    'primary_light': 'E3E3FD',  # --fd-blue-soft: fields and the decision panel
    'heading': '161616',        # --fd-ink: headings stay ink, blue is for actions
    'ink': '3A3A3A',            # --fd-text
    'muted': '666666',          # --fd-muted (4.6 : 1 on the soft blue, 5.7 : 1 on white)
    'hairline': 'DDDDDD',       # --fd-line
    'border_dark': '929292',    # --fd-disabled
    'accent': '000091',         # the demo line's lead: blue, the seam is the one red
    'red': 'E1000F',            # --fd-red (rouge Marianne): the seam only
}


def rgb(hex_colour):
    return RGBColor.from_string(hex_colour)


# --- low-level OOXML helpers -------------------------------------------------

def shade_cell(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement('w:shd')
    shd.set(qn('w:val'), 'clear')
    shd.set(qn('w:color'), 'auto')
    shd.set(qn('w:fill'), fill)
    tc_pr.append(shd)


def cell_borders(cell, **sides):
    """sides: top/bottom/left/right -> (size in eighths of a point, hex colour); unnamed sides get none."""
    tc_pr = cell._tc.get_or_add_tcPr()
    tc_borders = OxmlElement('w:tcBorders')
    for side in ('top', 'left', 'bottom', 'right'):
        el = OxmlElement(f'w:{side}')
        spec = sides.get(side)
        if spec:
            el.set(qn('w:val'), 'single')
            el.set(qn('w:sz'), str(spec[0]))
            el.set(qn('w:space'), '0')
            el.set(qn('w:color'), spec[1])
        else:
            el.set(qn('w:val'), 'nil')
        tc_borders.append(el)
    tc_pr.append(tc_borders)


def cell_valign(cell, value='center'):
    tc_pr = cell._tc.get_or_add_tcPr()
    v = OxmlElement('w:vAlign')
    v.set(qn('w:val'), value)
    tc_pr.append(v)


def table_margins(table, top=60, bottom=60, left=100, right=100):
    mar = OxmlElement('w:tblCellMar')
    for side, val in (('top', top), ('left', left), ('bottom', bottom), ('right', right)):
        el = OxmlElement(f'w:{side}')
        el.set(qn('w:w'), str(val))
        el.set(qn('w:type'), 'dxa')
        mar.append(el)
    table._tbl.tblPr.append(mar)


def table_width(table, cm):
    tbl_pr = table._tbl.tblPr
    w = tbl_pr.find(qn('w:tblW'))
    if w is None:
        w = OxmlElement('w:tblW')
        tbl_pr.append(w)
    w.set(qn('w:type'), 'dxa')
    w.set(qn('w:w'), str(int(Cm(cm).twips)))


def table_grid(table, widths_cm):
    """The column widths in the table grid, which LibreOffice and the office editors read before the cells' own widths."""
    grid = table._tbl.tblGrid
    for col, cm in zip(grid.findall(qn('w:gridCol')), widths_cm):
        col.set(qn('w:w'), str(int(Cm(cm).twips)))


def table_no_borders(table):
    borders = OxmlElement('w:tblBorders')
    for side in ('top', 'left', 'bottom', 'right', 'insideH', 'insideV'):
        el = OxmlElement(f'w:{side}')
        el.set(qn('w:val'), 'nil')
        borders.append(el)
    table._tbl.tblPr.append(borders)


def row_height(row, cm, rule='exact'):
    tr_pr = row._tr.get_or_add_trPr()
    h = OxmlElement('w:trHeight')
    h.set(qn('w:val'), str(int(Cm(cm).twips)))
    h.set(qn('w:hRule'), rule)
    tr_pr.append(h)


def paragraph_border(paragraph, side='bottom', size=6, colour='CCCCCC', space=4):
    p_pr = paragraph._p.get_or_add_pPr()
    p_bdr = OxmlElement('w:pBdr')
    el = OxmlElement(f'w:{side}')
    el.set(qn('w:val'), 'single')
    el.set(qn('w:sz'), str(size))
    el.set(qn('w:space'), str(space))
    el.set(qn('w:color'), colour)
    p_bdr.append(el)
    p_pr.append(p_bdr)


def run_shade(run, fill):
    r_pr = run._r.get_or_add_rPr()
    shd = OxmlElement('w:shd')
    shd.set(qn('w:val'), 'clear')
    shd.set(qn('w:color'), 'auto')
    shd.set(qn('w:fill'), fill)
    r_pr.append(shd)


def run_spacing(run, twentieths):
    r_pr = run._r.get_or_add_rPr()
    sp = OxmlElement('w:spacing')
    sp.set(qn('w:val'), str(twentieths))
    r_pr.append(sp)


def add_field(paragraph, instr):
    """A simple field (PAGE, NUMPAGES) the editor updates."""
    fld = OxmlElement('w:fldSimple')
    fld.set(qn('w:instr'), instr)
    r = OxmlElement('w:r')
    t = OxmlElement('w:t')
    t.text = '1'
    r.append(t)
    fld.append(r)
    paragraph._p.append(fld)


def set_tab_stop(paragraph, cm, alignment='right'):
    p_pr = paragraph._p.get_or_add_pPr()
    tabs = OxmlElement('w:tabs')
    tab = OxmlElement('w:tab')
    tab.set(qn('w:val'), alignment)
    tab.set(qn('w:pos'), str(int(Cm(cm).twips)))
    tabs.append(tab)
    p_pr.append(tabs)


class Numbering:
    """One decimal list definition; each list() call starts a fresh 1."""

    def __init__(self, doc, colour, hanging_cm=0.75):
        self.doc = doc
        self.numbering = doc.part.numbering_part.element
        existing = [int(a.get(qn('w:abstractNumId'))) for a in self.numbering.findall(qn('w:abstractNum'))]
        self.abstract_id = max(existing, default=-1) + 1
        abstract = OxmlElement('w:abstractNum')
        abstract.set(qn('w:abstractNumId'), str(self.abstract_id))
        mlt = OxmlElement('w:multiLevelType')
        mlt.set(qn('w:val'), 'singleLevel')
        abstract.append(mlt)
        lvl = OxmlElement('w:lvl')
        lvl.set(qn('w:ilvl'), '0')
        start = OxmlElement('w:start')
        start.set(qn('w:val'), '1')
        fmt = OxmlElement('w:numFmt')
        fmt.set(qn('w:val'), 'decimal')
        text = OxmlElement('w:lvlText')
        text.set(qn('w:val'), '%1.')
        jc = OxmlElement('w:lvlJc')
        jc.set(qn('w:val'), 'left')
        p_pr = OxmlElement('w:pPr')
        ind = OxmlElement('w:ind')
        ind.set(qn('w:left'), str(int(Cm(hanging_cm).twips)))
        ind.set(qn('w:hanging'), str(int(Cm(hanging_cm).twips)))
        p_pr.append(ind)
        r_pr = OxmlElement('w:rPr')
        r_pr.append(OxmlElement('w:b'))
        col = OxmlElement('w:color')
        col.set(qn('w:val'), colour)
        r_pr.append(col)
        for el in (start, fmt, text, jc, p_pr, r_pr):
            lvl.append(el)
        abstract.append(lvl)
        # abstractNum elements must precede num elements.
        nums = self.numbering.findall(qn('w:num'))
        if nums:
            nums[0].addprevious(abstract)
        else:
            self.numbering.append(abstract)

    def list(self):
        """A new num id whose count starts at 1."""
        existing = [int(n.get(qn('w:numId'))) for n in self.numbering.findall(qn('w:num'))]
        num_id = max(existing, default=0) + 1
        num = OxmlElement('w:num')
        num.set(qn('w:numId'), str(num_id))
        ref = OxmlElement('w:abstractNumId')
        ref.set(qn('w:val'), str(self.abstract_id))
        num.append(ref)
        override = OxmlElement('w:lvlOverride')
        override.set(qn('w:ilvl'), '0')
        so = OxmlElement('w:startOverride')
        so.set(qn('w:val'), '1')
        override.append(so)
        num.append(override)
        self.numbering.append(num)
        return num_id

    @staticmethod
    def apply(paragraph, num_id):
        p_pr = paragraph._p.get_or_add_pPr()
        num_pr = OxmlElement('w:numPr')
        ilvl = OxmlElement('w:ilvl')
        ilvl.set(qn('w:val'), '0')
        nid = OxmlElement('w:numId')
        nid.set(qn('w:val'), str(num_id))
        num_pr.append(ilvl)
        num_pr.append(nid)
        p_pr.insert(0, num_pr)


# --- the shared document frame ----------------------------------------------

class Frame:
    """A4 page, the organisation's palette, the shared styles, header and footer."""

    def __init__(self, palette):
        self.c = palette
        self.doc = Document()
        section = self.doc.sections[0]
        section.page_width, section.page_height = Cm(21), Cm(29.7)
        section.left_margin = section.right_margin = Cm(2.5)
        section.top_margin, section.bottom_margin = Cm(1.8), Cm(1.8)
        section.header_distance, section.footer_distance = Cm(0.9), Cm(0.9)
        self.section = section
        self.text_width_cm = 16.0
        self.styles()
        self.numbering = Numbering(self.doc, self.c['primary'])

    def style(self, name, base, size, bold=False, colour=None, before=0, after=0, line=1.25, keep_next=False, italic=False):
        doc = self.doc
        st = doc.styles[name] if name in [s.name for s in doc.styles] else doc.styles.add_style(name, 1)
        if base:
            st.base_style = doc.styles[base]
        st.font.name = FONT
        r_pr = st.element.get_or_add_rPr()
        r_fonts = r_pr.find(qn('w:rFonts'))
        # The template's theme font attributes would win over the named face.
        for attr in ('w:asciiTheme', 'w:hAnsiTheme', 'w:eastAsiaTheme', 'w:cstheme'):
            r_fonts.attrib.pop(qn(attr), None)
        for attr in ('w:ascii', 'w:hAnsi', 'w:eastAsia', 'w:cs'):
            r_fonts.set(qn(attr), FONT)
        st.font.size = Pt(size)
        st.font.bold = bold
        st.font.italic = italic
        st.font.color.rgb = rgb(colour or self.c['ink'])
        pf = st.paragraph_format
        pf.space_before = Pt(before)
        pf.space_after = Pt(after)
        pf.line_spacing = line
        pf.keep_with_next = keep_next
        return st

    def styles(self):
        c = self.c
        self.style('Normal', None, 10, after=5, line=1.3)
        # Word's own heading names, so the editor's navigation and the writer's
        # heading shortcuts keep working. Heading 1 is the document title,
        # Heading 2 a section, Heading 3 a sub-section.
        heading = c.get('heading', c['primary'])
        self.style('Heading 1', 'Normal', 18, bold=True, colour=heading, before=2, after=6, line=1.15, keep_next=True)
        self.style('Heading 2', 'Normal', 11.5, bold=True, colour=heading, before=7, after=2, line=1.2, keep_next=True)
        self.style('Heading 3', 'Normal', 10, bold=True, colour=c['ink'], before=8, after=2, line=1.2, keep_next=True)
        self.style('Body', 'Normal', 10, after=3, line=1.3)
        self.style('Kicker', 'Normal', 8.5, bold=True, colour=c['primary'], after=2, line=1.2, keep_next=True)
        self.style('Meta', 'Normal', 9, colour=c['muted'], after=0, line=1.3)
        self.style('Label', 'Normal', 8.5, bold=True, colour=c['muted'], after=0, line=1.2)
        self.style('Value', 'Normal', 10, after=0, line=1.3)
        self.style('Small', 'Normal', 7.5, colour=c['muted'], after=0, line=1.3)
        self.style('List Item', 'Normal', 10, after=3, line=1.3)

    # placeholders -----------------------------------------------------------

    def field(self, paragraph, text):
        """A placeholder: muted text on the palette's light tint, so the writer sees what to type over."""
        run = paragraph.add_run(text)
        run.font.color.rgb = rgb(self.c['muted'])
        run_shade(run, self.c['primary_light'])
        return run

    # blocks -----------------------------------------------------------------

    def kicker(self, text):
        p = self.doc.add_paragraph(style='Kicker')
        run_spacing(p.add_run(text.upper()), 30)
        return p

    def title(self, text, placeholder=False):
        p = self.doc.add_paragraph(style='Heading 1')
        if placeholder:
            self.field(p, text)
        else:
            p.add_run(text)
        return p

    def meta_table(self, rows, label_cm=4.0):
        """Rows of (label, value, is_placeholder). A hairline under each row, labels in the muted ink."""
        table = self.doc.add_table(rows=0, cols=2)
        table.autofit = False
        table.alignment = WD_TABLE_ALIGNMENT.LEFT
        table_no_borders(table)
        table_width(table, self.text_width_cm)
        value_cm = self.text_width_cm - label_cm
        table_grid(table, (label_cm, value_cm))
        for label, value, placeholder in rows:
            k, v = table.add_row().cells
            k.width, v.width = Cm(label_cm), Cm(value_cm)
            cell_borders(k, bottom=(4, self.c['hairline']))
            cell_borders(v, bottom=(4, self.c['hairline']))
            k.paragraphs[0].style = self.doc.styles['Label']
            k.paragraphs[0].add_run(label)
            k.paragraphs[0].paragraph_format.space_before = Pt(1)
            v.paragraphs[0].style = self.doc.styles['Value']
            for i, line in enumerate(value.split('\n')):
                p = v.paragraphs[0] if i == 0 else v.add_paragraph(style='Value')
                if placeholder:
                    self.field(p, line)
                else:
                    p.add_run(line)
        table_margins(table, top=30, bottom=30, left=0, right=120)
        self.gap(6)
        return table

    def heading(self, text, level=2):
        return self.doc.add_paragraph(text, style=f'Heading {level}')

    def body(self, text, placeholder=False):
        p = self.doc.add_paragraph(style='Body')
        if placeholder:
            self.field(p, text)
        else:
            p.add_run(text)
        return p

    def numbered(self, items, placeholder=False):
        """A fresh 1., 2., 3. list. Items are strings, or lists of (text, is_placeholder) run specs."""
        num_id = self.numbering.list()
        paragraphs = []
        for item in items:
            p = self.doc.add_paragraph(style='List Item')
            Numbering.apply(p, num_id)
            if isinstance(item, str):
                item = [(item, placeholder)]
            for text, is_placeholder in item:
                if is_placeholder:
                    self.field(p, text)
                else:
                    p.add_run(text)
            paragraphs.append(p)
        return paragraphs

    def callout(self, heading, build):
        """A tinted panel with a strong left edge, for the decision the reader is asked for."""
        table = self.doc.add_table(rows=1, cols=1)
        table.autofit = False
        table_no_borders(table)
        table_width(table, self.text_width_cm)
        cell = table.rows[0].cells[0]
        cell.width = Cm(self.text_width_cm)
        shade_cell(cell, self.c['primary_light'])
        cell_borders(cell, left=(18, self.c['primary']))
        p = cell.paragraphs[0]
        p.style = self.doc.styles['Heading 2']
        p.paragraph_format.space_before = Pt(0)
        p.add_run(heading)
        build(cell)
        # Inner spacing by paragraph indents, so the panel spans the full measure.
        inset = Cm(0.45)
        for q in cell.paragraphs:
            q.paragraph_format.right_indent = inset
            if q._p.pPr is not None and q._p.pPr.find(qn('w:numPr')) is not None:
                q.paragraph_format.left_indent = inset + Cm(0.75)
                q.paragraph_format.first_line_indent = Cm(-0.75)
            else:
                q.paragraph_format.left_indent = inset
        cell.paragraphs[-1].paragraph_format.space_after = Pt(2)
        table_margins(table, top=80, bottom=80, left=0, right=0)
        self.gap(4)
        return table

    def cell_body(self, cell, text, placeholder=False):
        p = cell.add_paragraph(style='Body')
        if placeholder:
            self.field(p, text)
        else:
            p.add_run(text)
        return p

    def cell_numbered(self, cell, items, placeholder=False):
        num_id = self.numbering.list()
        for item in items:
            p = cell.add_paragraph(style='List Item')
            Numbering.apply(p, num_id)
            if placeholder:
                self.field(p, item)
            else:
                p.add_run(item)

    def gap(self, after=6):
        """A small gap between two tables (two adjacent tables would merge into one)."""
        p = self.doc.add_paragraph(style='Small')
        p.paragraph_format.line_spacing = 1.0
        p.paragraph_format.space_after = Pt(after)
        p.add_run(' ').font.size = Pt(2)
        return p

    # header and footer --------------------------------------------------------

    def header(self, right_lines, left_build, under=None, before=None, left_cm=8.5):
        """under: (colour, size in eighths of a point) of the line under the header; the palette's primary at 1 pt by default.
        before: builds what sits above the mark row (the seam), given the header. left_cm: the width of the mark's cell."""
        header = self.section.header
        if before:
            before(header)
        table = header.add_table(rows=1, cols=2, width=Cm(self.text_width_cm))
        table.autofit = False
        table_no_borders(table)
        table_width(table, self.text_width_cm)
        left, right = table.rows[0].cells
        left.width, right.width = Cm(left_cm), Cm(self.text_width_cm - left_cm)
        table_grid(table, (left_cm, self.text_width_cm - left_cm))
        cell_valign(left, 'bottom')
        cell_valign(right, 'bottom')
        left_build(left)
        for i, (line, bold) in enumerate(right_lines):
            p = right.paragraphs[0] if i == 0 else right.add_paragraph()
            p.style = self.doc.styles['Meta']
            p.alignment = WD_ALIGN_PARAGRAPH.RIGHT
            run = p.add_run(line)
            run.bold = bold
            if bold:
                run.font.color.rgb = rgb(self.c['primary'])
        table_margins(table, top=0, bottom=60, left=0, right=0)
        # python-docx gives the header one empty paragraph; it must stay (a
        # header needs a paragraph), so it becomes the rule under the table.
        rule = header.paragraphs[0]
        rule._p.getparent().remove(rule._p)
        header._element.append(rule._p)
        rule.style = self.doc.styles['Small']
        rule.paragraph_format.space_after = Pt(0)
        rule.paragraph_format.line_spacing = 0.6
        colour, size = under or (self.c['primary'], 8)
        paragraph_border(rule, 'bottom', size=size, colour=colour, space=1)
        return header

    def footer(self, left_text, left_placeholder=None, note=None, words=('Pagina', 'van'), demo_lead='Dit is een demo. '):
        footer = self.section.footer
        p = footer.paragraphs[0]
        p.style = self.doc.styles['Small']
        paragraph_border(p, 'top', size=4, colour=self.c['hairline'], space=6)
        set_tab_stop(p, self.text_width_cm, 'right')
        p.add_run(left_text)
        if left_placeholder:
            self.field(p, left_placeholder)
        p.add_run('\t' + words[0] + ' ')
        add_field(p, 'PAGE')
        p.add_run(' ' + words[1] + ' ')
        add_field(p, 'NUMPAGES')
        if note:
            n = footer.add_paragraph(style='Small')
            n.paragraph_format.space_before = Pt(2)
            lead = n.add_run(demo_lead)
            lead.bold = True
            lead.font.color.rgb = rgb(self.c['accent'])
            n.add_run(note)
        return footer

    def save(self, path, title, subject, creator, language='nl-NL'):
        self.doc.core_properties.title = title
        self.doc.core_properties.subject = subject
        self.doc.core_properties.author = creator
        self.doc.core_properties.comments = ''
        self.doc.core_properties.language = language
        path.parent.mkdir(parents=True, exist_ok=True)
        self.doc.save(path)
        print(path.relative_to(ROOT))


# --- Nota (Ministerie van Voorbeeldzaken) ------------------------------------

MINISTRY = 'Ministerie van Voorbeeldzaken'
NOTA_DEMO = 'Het Ministerie van Voorbeeldzaken is fictief; alle personen, zaken en stukken zijn verzonnen.'


def ministry_mark(frame, cell):
    p = cell.paragraphs[0]
    p.style = frame.doc.styles['Meta']
    p.paragraph_format.space_after = Pt(0)
    run = p.add_run(MINISTRY)
    run.bold = True
    run.font.size = Pt(12)
    run.font.color.rgb = rgb(frame.c['primary'])


def build_nota():
    """The beleidsnota package's starting document: every value is a field."""
    f = Frame(RIJKS)
    f.header([('Nota', True), ('Beleidsnota', False)], lambda cell: ministry_mark(f, cell))

    org = f.doc.add_paragraph(style='Meta')
    org.add_run(MINISTRY + '  ·  ')
    f.field(org, 'Directoraat-generaal  ·  Directie')
    org.paragraph_format.space_after = Pt(12)

    f.kicker('Nota')
    f.title('Onderwerp van de nota', placeholder=True)
    f.meta_table([
        ('Aan', 'de minister, via de directeur-generaal', True),
        ('Van', 'directie', True),
        ('Datum', 'datum', True),
        ('Kenmerk', 'kenmerk', True),
        ('Zaaknummer', 'zaaknummer', True),
        ('Rubricering', 'Departementaal vertrouwelijk / intern', True),
        ('Parafen', 'opsteller, afdelingshoofd, directeur, directeur-generaal', True),
    ])

    def decision(cell):
        f.cell_body(cell, 'U wordt gevraagd:')
        f.cell_numbered(cell, ['in te stemmen met ...', 'kennis te nemen van ...'], placeholder=True)

    f.callout('Beslispunten', decision)

    for heading, text in [
        ('Aanleiding', 'Waarom deze nota nu aan u wordt voorgelegd.'),
        ('Kernpunten', 'De belangrijkste punten in het kort.'),
        ('Toelichting', 'Achtergrond, afwegingen en het advies van betrokken partijen.'),
        ('Juridische toets', 'De uitkomst van de juridische toets.'),
        ('Financiële gevolgen', 'Kosten, dekking en gevolgen voor de begroting.'),
        ('Communicatie', 'Wie wordt geïnformeerd, hoe en wanneer.'),
        ('Vervolg', 'De stappen na uw besluit.'),
    ]:
        f.heading(heading)
        f.body(text, placeholder=True)

    f.heading('Bijlagen')
    f.numbered(['De stukken die bij deze nota horen.'], placeholder=True)

    f.footer(MINISTRY + '  ·  Nota  ·  ', left_placeholder='Rubricering', note=NOTA_DEMO)
    f.save(SETTINGS / 'packages' / 'beleidsnota' / 'documents' / 'Nota.docx', 'Nota', 'Beleidsnota', MINISTRY)


# --- Nota hoofdlijnen Wdto v3 (voorbeeldzaken example set) --------------------

WDTO_TITLE = 'Nota hoofdlijnen wetsvoorstel digitale toegang overheidsdiensten (Wdto)'
WDTO_DATE = '2026-12-03T04:23:29Z'


def comment(frame, runs, author, initials, paragraphs):
    """A Word review comment on the runs, with its date kept as the example set shipped it."""
    c = frame.doc.add_comment(runs, text=paragraphs[0], author=author, initials=initials)
    for extra in paragraphs[1:]:
        c.add_paragraph(extra)
    c._comment_elm.set(qn('w:date'), WDTO_DATE)
    return c


def build_wdto():
    f = Frame(RIJKS)
    f.header([('Nota 2026-0471  ·  versie 3', True), ('Departementaal vertrouwelijk', False)], lambda cell: ministry_mark(f, cell))

    org = f.doc.add_paragraph(style='Meta')
    org.add_run(MINISTRY + '  ·  Directoraat-generaal Digitale Overheid  ·  Directie Beleid')
    org.paragraph_format.space_after = Pt(12)

    f.kicker('Nota')
    f.title(WDTO_TITLE)
    f.meta_table([
        ('Kenmerk', 'Nota 2026-0471  ·  versie 3', False),
        ('Aan', 'de minister, via de directeur-generaal Digitale Overheid', False),
        ('Van', 'directie Beleid', False),
        ('Opsteller', 'Wouter Dijkstra  ·  medeparaaf Daan Mulder (juridisch adviseur)', False),
        ('Datum', '30 november 2026', False),
        ('Dossier', 'Wetsvoorstel digitale toegang overheidsdiensten (DOS-2026-014)', False),
        ('Bespreken in', 'ministerstaf van donderdag 4 december, 10:00', False),
    ])

    f.heading('Aanleiding')
    f.body(
        'De internetconsultatie van het wetsvoorstel is op 1 december gesloten met 23 reacties. De uitkomsten vragen om '
        'twee aanpassingen van de hoofdlijnen en om een brief aan de Tweede Kamer voor het kerstreces.'
    )

    def decision(cell):
        f.cell_body(
            cell,
            'Instemmen met de hoofdlijnen van het wetsvoorstel Wdto en met de brief aan de Tweede Kamer over de uitkomst '
            'van de internetconsultatie, zodat beide na de ministerstaf van 4 december kunnen worden verzonden.',
        )

    f.callout('Gevraagd besluit', decision)

    f.heading('Kern')
    kern = f.numbered([
        [
            ('Elke overheidsdienst wordt binnen twee jaar na inwerkingtreding ook digitaal toegankelijk, met een loket als '
             'vangnet voor wie dat niet kan of wil. ', False),
            ('In artikel 4, tweede lid, wordt de dienst digitaal aangeboden ("moet", na het advies van de toezichthouder).', False),
        ],
        [
            ('Gemeenten en uitvoerders krijgen een invoeringstermijn van 24 maanden in plaats van 18;', False),
            (' dat is de belangrijkste uitkomst van de internetconsultatie en sluit aan op de uitvoeringstoets.', False),
        ],
        [
            ('De Kamer krijgt de hoofdlijnen en het consultatieverslag in één brief, ', False),
            ('uiterlijk 19 december,', False),
            (' zodat het wetsvoorstel in het eerste kwartaal van 2027 naar de Raad van State kan.', False),
        ],
    ])
    comment(f, kern[0].runs[1], 'Daan Mulder', 'DM', [
        'Na het advies van de toezichthouder wordt "kan" hier "moet". Juridisch houdbaar: het loket als vangnet borgt de evenredigheid.',
        'Wouter Dijkstra: Verwerkt in versie 3, zie ook de toelichting. (opgelost)',
    ])
    comment(f, kern[1].runs[0], 'Femke de Wit', 'FW', [
        '24 maanden is ook wat de uitvoeringstoets uitwijst. Graag in de toelichting naar de toets verwijzen, dan hoeft de DG niet te zoeken.',
        'Wouter Dijkstra: Toegevoegd onder Toelichting met bijlage 3. Laat je weten of dit zo volstaat?',
    ])
    comment(f, kern[2].runs[1], 'Yasmin Bouzid', 'YB', [
        'Woordvoering wil de Kamerbrief op dezelfde dag als het consultatieverslag. Klopt 19 december nog als de ministerstaf op 4 december akkoord gaat?',
    ])

    f.heading('Toelichting')
    f.body(
        'De Koepel Digitale Gemeenten, het Platform Uitvoeringsorganisaties en veertien gemeenten vragen een langere '
        'invoeringstermijn; de uitvoeringstoets (bijlage 3) komt op 24 maanden uit. Gemeente Zuiddrecht wijst op de '
        'samenloop met de eigen dienstverleningsagenda en vraagt om een gezamenlijke invoeringskalender.'
    )
    f.body(
        'De toezichthouder adviseert om de digitale plicht dwingend te formuleren. De wetgevingstoets (Daan Mulder, 1 december) '
        'acht dat houdbaar zolang het loket als vangnet in de wet staat; artikel 4 is daarop aangepast.'
    )

    f.heading('Bijlagen')
    f.numbered([
        'Brief aan de Tweede Kamer, concept',
        'Advies toezichthouder over de Wdto',
        'Uitvoeringstoets Platform Uitvoeringsorganisaties, concept',
    ])

    f.footer(MINISTRY + '  ·  Nota 2026-0471  ·  Departementaal vertrouwelijk', note=NOTA_DEMO)
    f.save(
        SETTINGS / 'example-sets' / 'voorbeeldzaken' / 'Nota hoofdlijnen Wdto v3.docx',
        WDTO_TITLE, 'Nota 2026-0471, versie 3', 'Wouter Dijkstra',
    )


# --- Collegeadvies (Gemeente Zuiddrecht) --------------------------------------

MUNICIPALITY = 'Gemeente Zuiddrecht'
COLLEGE_DEMO = 'Gemeente Zuiddrecht is fictief; alle personen, zaken en stukken zijn verzonnen.'


def municipality_mark(frame, cell):
    p = cell.paragraphs[0]
    p.paragraph_format.space_after = Pt(0)
    p.add_run().add_picture(str(ASSETS / 'zuiddrecht-logo.png'), width=Cm(4.9))


def brand_stripe(frame):
    """De drie banen: red, blue, red in 6 : 3 : 1, drawn as one thin table row."""
    c = frame.c
    table = frame.doc.add_table(rows=1, cols=3)
    table.autofit = False
    table_no_borders(table)
    table_width(table, frame.text_width_cm)
    total = frame.text_width_cm
    widths = (total * 0.6, total * 0.3, total * 0.1)
    fills = (c['accent'], c['primary'], c['accent'])
    for cell, w, fill in zip(table.rows[0].cells, widths, fills):
        cell.width = Cm(w)
        shade_cell(cell, fill)
        p = cell.paragraphs[0]
        p.style = frame.doc.styles['Small']
        p.paragraph_format.line_spacing = 0.5
        p.paragraph_format.space_after = Pt(0)
        p.add_run(' ').font.size = Pt(2)
    row_height(table.rows[0], 0.14)
    table_margins(table, top=0, bottom=0, left=0, right=0)
    frame.gap(8)


def build_collegeadvies():
    f = Frame(ZUIDDRECHT)
    f.header([('Collegeadvies', True), ('College van burgemeester en wethouders', False)], lambda cell: municipality_mark(f, cell))
    brand_stripe(f)

    f.kicker('Collegeadvies')
    f.title('Onderwerp van het voorstel', placeholder=True)
    f.meta_table([
        ('Zaaknummer', 'zaaknummer', True),
        ('Portefeuillehouder', 'wethouder', True),
        ('Steller', 'naam, telefoonnummer', True),
        ('Afdeling', 'afdeling of team', True),
        ('Datum', 'datum', True),
        ('Vergadering college B&W', 'datum van de collegevergadering', True),
        ('Openbaarheid', 'Openbaar / Niet openbaar tot ...', True),
    ], label_cm=4.6)

    def decision(cell):
        f.cell_body(cell, 'Het college besluit:')
        f.cell_numbered(cell, ['...', '...'], placeholder=True)

    f.callout('Voorgesteld besluit', decision)

    for heading, text in [
        ('Inleiding', 'Aanleiding en achtergrond van het voorstel.'),
        ('Beoogd effect', 'Wat het besluit moet bereiken.'),
        ('Argumenten', 'Waarom dit het juiste besluit is.'),
        ("Kanttekeningen en risico's", 'Wat ertegen pleit en hoe daarmee wordt omgegaan.'),
        ('Financiën', 'Kosten, dekking en gevolgen voor de begroting.'),
        ('Communicatie', 'Wie wordt geïnformeerd, hoe en wanneer.'),
        ('Vervolg', 'De stappen na het besluit.'),
    ]:
        f.heading(heading)
        f.body(text, placeholder=True)

    f.heading('Bijlagen')
    f.numbered(['De stukken die bij dit advies horen.'], placeholder=True)

    f.footer(MUNICIPALITY + '  ·  Collegeadvies  ·  ', left_placeholder='Openbaarheid', note=COLLEGE_DEMO)
    f.save(SETTINGS / 'packages' / 'besluitvorming' / 'documents' / 'Collegeadvies.docx', 'Collegeadvies', 'College-besluit', MUNICIPALITY)


# --- Policy brief (Joint Office for Shared Workplaces, La Frankendesk) --------

JOINT_OFFICE = 'Joint Office for Shared Workplaces'
BRIEF_DEMO = 'The Joint Office for Shared Workplaces is fictional; all people, cases and documents are invented.'


def joint_office_mark(frame, cell):
    """The La Frankendesk emblem with the organisation's name beside it, in bleu France."""
    p = cell.paragraphs[0]
    p.style = frame.doc.styles['Meta']
    p.paragraph_format.space_after = Pt(0)
    p.add_run().add_picture(str(ASSETS / 'frankendesk-emblem.png'), height=Cm(1.0))
    run = p.add_run('  ' + JOINT_OFFICE)
    run.bold = True
    run.font.size = Pt(11.5)
    run.font.color.rgb = rgb(frame.c['primary'])


def tricolore_seam(frame, header):
    """The seam that opens every La Frankendesk page: bleu France, the hairline grey, rouge Marianne, three equal parts."""
    c = frame.c
    table = header.add_table(rows=1, cols=3, width=Cm(frame.text_width_cm))
    table.autofit = False
    table_no_borders(table)
    table_width(table, frame.text_width_cm)
    third = frame.text_width_cm / 3
    table_grid(table, (third, third, third))
    for cell, fill in zip(table.rows[0].cells, (c['primary'], c['hairline'], c['red'])):
        cell.width = Cm(third)
        shade_cell(cell, fill)
        p = cell.paragraphs[0]
        p.style = frame.doc.styles['Small']
        p.paragraph_format.line_spacing = 0.5
        p.paragraph_format.space_after = Pt(0)
        p.add_run(' ').font.size = Pt(2)
    row_height(table.rows[0], 0.14)
    table_margins(table, top=0, bottom=0, left=0, right=0)
    # Two tables in a row would merge into one; a 2 pt paragraph keeps them apart.
    gap = header.add_paragraph(style='Small')
    gap.paragraph_format.line_spacing = 1.0
    gap.paragraph_format.space_after = Pt(4)
    gap.add_run(' ').font.size = Pt(2)


def build_policy_brief():
    """The La Frankendesk set's English starting document: every value is a field."""
    f = Frame(FRANKENDESK)
    f.header(
        [('Policy brief', True), ('For decision by the Director', False)],
        lambda cell: joint_office_mark(f, cell),
        under=(f.c['hairline'], 4),
        before=lambda header: tricolore_seam(f, header),
        left_cm=10.5,
    )

    org = f.doc.add_paragraph(style='Meta')
    org.add_run(JOINT_OFFICE + '  ·  ')
    f.field(org, 'Unit  ·  Team')
    org.paragraph_format.space_after = Pt(12)

    f.kicker('Policy brief')
    f.title('Subject of the brief', placeholder=True)
    f.meta_table([
        ('To', 'the Director, through the Head of Unit', True),
        ('From', 'unit', True),
        ('Date', 'date', True),
        ('Reference', 'reference', True),
        ('Case number', 'case number', True),
        ('Classification', 'Internal / Restricted', True),
        ('Approvals', 'author, legal adviser, head of unit', True),
    ])

    def decision(cell):
        f.cell_body(cell, 'The Director is asked:')
        f.cell_numbered(cell, ['to approve ...', 'to take note of ...'], placeholder=True)

    f.callout('Decision requested', decision)

    for heading, text in [
        ('Background', 'Why this brief is put to the Director now.'),
        ('Key points', 'The main points in brief.'),
        ('Analysis', 'Background, considerations and the advice of the parties involved.'),
        ('Legal review', 'The outcome of the legal review.'),
        ('Financial consequences', 'Costs, funding and consequences for the budget.'),
        ('Communication', 'Who is informed, how and when.'),
        ('Next steps', 'The steps after the decision.'),
    ]:
        f.heading(heading)
        f.body(text, placeholder=True)

    f.heading('Annexes')
    f.numbered(['The documents that belong with this brief.'], placeholder=True)

    f.footer(JOINT_OFFICE + '  ·  Policy brief  ·  ', left_placeholder='Classification', note=BRIEF_DEMO,
             words=('Page', 'of'), demo_lead='This is a demo. ')
    f.save(SETTINGS / 'example-sets' / 'frankendesk' / 'Policy brief.docx', 'Policy brief', 'Policy brief', JOINT_OFFICE, language='en-GB')


BUILDERS = {'nota': build_nota, 'collegeadvies': build_collegeadvies, 'wdto': build_wdto, 'policy-brief': build_policy_brief}

if __name__ == '__main__':
    for name in sys.argv[1:] or list(BUILDERS):
        BUILDERS[name]()

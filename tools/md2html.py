#!/usr/bin/env python3
"""Convert Milestone 2.md to a print-ready HTML file.

Self-contained: no markdown library required. Handles the subset used by the
report — headings, pipe tables, fenced code, lists, blockquotes, rules, and
inline bold/code — then wraps it in A4 print CSS for the browser's PDF export.
"""

import html
import io
import re
import sys

SRC = "Milestone 2.md"
OUT = "milestone-2.html"


def inline(text: str) -> str:
    """Escape then apply inline markdown, protecting code spans first."""
    spans = []

    def stash(match):
        spans.append(html.escape(match.group(1)))
        return f"\x00{len(spans) - 1}\x00"

    text = re.sub(r"`([^`]+)`", stash, text)
    text = html.escape(text)
    text = re.sub(r"\*\*([^*]+)\*\*", r"<strong>\1</strong>", text)
    text = re.sub(r"(?<![\w*])\*([^*\n]+)\*(?![\w*])", r"<em>\1</em>", text)
    text = re.sub(r"\[([^\]]+)\]\(([^)]+)\)", r'<a href="\2">\1</a>', text)

    for i, span in enumerate(spans):
        text = text.replace(f"\x00{i}\x00", f"<code>{span}</code>")

    return text


def convert(md: str) -> str:
    lines = md.split("\n")
    out = []
    i = 0
    in_list = None  # 'ul' | 'ol'

    def close_list():
        nonlocal in_list
        if in_list:
            out.append(f"</{in_list}>")
            in_list = None

    while i < len(lines):
        line = lines[i]
        stripped = line.strip()

        # fenced code
        if stripped.startswith("```"):
            close_list()
            lang = stripped[3:].strip()
            i += 1
            block = []
            while i < len(lines) and not lines[i].strip().startswith("```"):
                block.append(lines[i])
                i += 1
            i += 1
            out.append(f'<pre class="code"><code>{html.escape(chr(10).join(block))}</code></pre>')
            continue

        # blank
        if not stripped:
            close_list()
            i += 1
            continue

        # horizontal rule
        if re.fullmatch(r"-{3,}", stripped):
            close_list()
            out.append('<hr class="rule">')
            i += 1
            continue

        # table: header row followed by a separator row
        if stripped.startswith("|") and i + 1 < len(lines) and re.match(r"^\|[\s:|-]+\|$", lines[i + 1].strip()):
            close_list()
            header = [c.strip() for c in stripped.strip("|").split("|")]
            aligns = []
            for cell in lines[i + 1].strip().strip("|").split("|"):
                cell = cell.strip()
                if cell.startswith(":") and cell.endswith(":"):
                    aligns.append("center")
                elif cell.endswith(":"):
                    aligns.append("right")
                else:
                    aligns.append("left")
            i += 2
            rows = []
            while i < len(lines) and lines[i].strip().startswith("|"):
                rows.append([c.strip() for c in lines[i].strip().strip("|").split("|")])
                i += 1

            out.append('<table class="tbl">')
            out.append("<thead><tr>")
            for n, cell in enumerate(header):
                align = aligns[n] if n < len(aligns) else "left"
                out.append(f'<th style="text-align:{align}">{inline(cell)}</th>')
            out.append("</tr></thead><tbody>")
            for row in rows:
                out.append("<tr>")
                for n, cell in enumerate(row):
                    align = aligns[n] if n < len(aligns) else "left"
                    out.append(f'<td style="text-align:{align}">{inline(cell)}</td>')
                out.append("</tr>")
            out.append("</tbody></table>")
            continue

        # headings
        m = re.match(r"^(#{1,6})\s+(.*)$", stripped)
        if m:
            close_list()
            level = len(m.group(1))
            out.append(f'<h{level} class="h{level}">{inline(m.group(2))}</h{level}>')
            i += 1
            continue

        # blockquote
        if stripped.startswith(">"):
            close_list()
            block = []
            while i < len(lines) and lines[i].strip().startswith(">"):
                block.append(lines[i].strip()[1:].strip())
                i += 1
            out.append(f'<blockquote>{inline(" ".join(block))}</blockquote>')
            continue

        # ordered list
        m = re.match(r"^\d+\.\s+(.*)$", stripped)
        if m:
            if in_list != "ol":
                close_list()
                out.append("<ol>")
                in_list = "ol"
            out.append(f"<li>{inline(m.group(1))}</li>")
            i += 1
            continue

        # bullet list
        if re.match(r"^[-*]\s+", stripped):
            if in_list != "ul":
                close_list()
                out.append("<ul>")
                in_list = "ul"
            out.append(f"<li>{inline(re.sub(r'^[-*]\s+', '', stripped))}</li>")
            i += 1
            continue

        close_list()
        out.append(f"<p>{inline(stripped)}</p>")
        i += 1

    close_list()
    return "\n".join(out)


CSS = """
@page {
  size: A4;
  margin: 16mm 14mm 18mm 14mm;
  @bottom-right { content: counter(page); font-size: 8pt; color: #7B8197; }
}

/* Running footer; Chromium honours @page boxes only in some versions, so a
   fixed element provides the page number where the box is ignored. */
.page-num { position: fixed; bottom: 6mm; right: 14mm; font-size: 8pt; color: #7B8197; }
* { box-sizing: border-box; }
body {
  font-family: "Segoe UI", Arial, sans-serif;
  font-size: 9.6pt; line-height: 1.55; color: #1b1b1b; margin: 0;
  -webkit-print-color-adjust: exact; print-color-adjust: exact;
}
h1, h2, h3, h4 { font-family: "Segoe UI", Arial, sans-serif; color: #20265B; page-break-after: avoid; overflow-wrap: break-word; }
h1.h1 { font-size: 19pt; margin: 26pt 0 12pt; padding-bottom: 6pt; border-bottom: 2.5pt solid #20265B; page-break-before: always; }
h1.h1:first-of-type { page-break-before: avoid; }
h2.h2 { font-size: 13.5pt; margin: 20pt 0 8pt; padding-bottom: 4pt; border-bottom: 1pt solid #D8DCE8; }
h3.h3 { font-size: 11pt; margin: 15pt 0 6pt; color: #3A3F58; }
h4.h4 { font-size: 10pt; margin: 12pt 0 5pt; color: #3A3F58; }
p { margin: 0 0 8pt; text-align: justify; overflow-wrap: break-word; word-wrap: break-word; }
body { overflow-wrap: break-word; }
ul, ol { margin: 0 0 9pt; padding-left: 17pt; }
li { margin-bottom: 3.5pt; }
strong { color: #20265B; }
code { font-family: Consolas, "Courier New", monospace; font-size: 8.6pt; background: #EEF0F6; padding: 0.5pt 3pt; border-radius: 2pt; }
pre.code { background: #F7F8FC; border: 0.75pt solid #D8DCE8; border-left: 3pt solid #5B63E8; border-radius: 3pt; padding: 8pt 10pt; overflow-wrap: break-word; white-space: pre-wrap; page-break-inside: avoid; margin: 0 0 10pt; }
pre.code code { background: none; padding: 0; font-size: 8.1pt; line-height: 1.42; }
table.tbl { width: 100%; border-collapse: collapse; margin: 8pt 0 12pt; font-size: 8.4pt; page-break-inside: auto; }
table.tbl thead { display: table-header-group; }
table.tbl tr { page-break-inside: avoid; }
table.tbl th { background: #20265B; color: #fff; text-align: left; padding: 5pt 6pt; font-weight: 600; font-size: 8.2pt; border: 0.5pt solid #20265B; }
table.tbl td { padding: 4pt 6pt; border: 0.5pt solid #D8DCE8; vertical-align: top; overflow-wrap: anywhere; word-break: break-word; }
table.tbl { table-layout: fixed; }
table.tbl th:first-child, table.tbl td:first-child { width: 14%; }
table.tbl tbody tr:nth-child(even) { background: #F7F8FC; }
blockquote { margin: 0 0 12pt; padding: 8pt 12pt; background: #FFF3E5; border-left: 3pt solid #F28C28; color: #3A3F58; font-size: 9pt; }
blockquote p { margin: 0; }
hr.rule { border: 0; border-top: 0.75pt solid #D8DCE8; margin: 14pt 0; }
a { color: #5B63E8; text-decoration: none; }
/* The report opens with its own H1; no synthetic cover page. */
"""


def main() -> int:
    md = io.open(SRC, encoding="utf-8").read()
    body = convert(md)

    page = f"""<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Laporan Milestone 2 — NIMIE</title>
<meta name="author" content="Tim NIMIE — TI-2G">
<meta name="description" content="Laporan Milestone 2 sistem NIMIE (Nina Rasa)">
<style>{CSS}</style>
</head>
<body>
{body}
</body>
</html>"""

    io.open(OUT, "w", encoding="utf-8", newline="").write(page)
    print(f"wrote {OUT} ({len(page):,} bytes)")
    return 0


if __name__ == "__main__":
    sys.exit(main())

#!/usr/bin/env python3
"""Render the technical documentation to print-ready HTML.

Handles the subset used by docs/Dokumentasi-Teknis.md: headings, pipe tables,
fenced code, lists, blockquotes, inline bold/italic/code, raw HTML blocks
(including inline SVG), and explicit page breaks.

No markdown library: the input is ours, and a hand-written converter is easier
to verify than a dependency's behaviour on a document this size.
"""

import html
import io
import re
import sys

SRC = "docs/Dokumentasi-Teknis.md"
OUT = "docs/Dokumentasi-Teknis.html"


def inline(text: str) -> str:
    """Escape, then apply inline markdown, protecting code spans first."""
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
    n = len(lines)

    while i < n:
        line = lines[i]

        # --- fenced code / svg -------------------------------------------
        fence = re.match(r"^```(\w*)\s*$", line)
        if fence:
            lang = fence.group(1)
            i += 1
            body = []

            while i < n and not lines[i].startswith("```"):
                body.append(lines[i])
                i += 1

            i += 1  # closing fence

            if lang == "svg":
                # Pass the SVG through untouched; it is already valid markup.
                out.append("\n".join(body))
            else:
                out.append(
                    f'<pre class="code code--{lang or "text"}"><code>'
                    + html.escape("\n".join(body))
                    + "</code></pre>"
                )
            continue

        # --- raw HTML block ----------------------------------------------
        # <svg> is passed through verbatim: it is already markup and escaping
        # it would be wrong. A <div> wrapper is ours, so its *contents* still
        # need inline markdown applied — otherwise **bold** inside a callout
        # renders as literal asterisks.
        if re.match(r"^<svg\b", line):
            body = [line]

            if "</svg>" not in line:
                i += 1
                while i < n:
                    body.append(lines[i])
                    if "</svg>" in lines[i]:
                        break
                    i += 1

            out.append("\n".join(body))
            i += 1
            continue

        if re.match(r"^<div\b", line):
            body = [line]

            if "</div>" not in line:
                i += 1
                while i < n:
                    body.append(lines[i])
                    if "</div>" in lines[i]:
                        break
                    i += 1

            # Inline markdown per line, but leave HTML tags alone.
            converted = []
            for raw in body:
                if raw.strip().startswith("<") or raw.strip() == "":
                    converted.append(raw)
                else:
                    converted.append(inline(raw))

            out.append("\n".join(converted))
            i += 1
            continue

        # --- heading ------------------------------------------------------
        heading = re.match(r"^(#{1,4})\s+(.*)$", line)
        if heading:
            level = len(heading.group(1))
            out.append(f"<h{level}>{inline(heading.group(2))}</h{level}>")
            i += 1
            continue

        # --- horizontal rule ---------------------------------------------
        if re.match(r"^---+$", line.strip()):
            out.append("<hr>")
            i += 1
            continue

        # --- table --------------------------------------------------------
        if line.startswith("|") and i + 1 < n and re.match(r"^\|[\s:|-]+\|$", lines[i + 1]):
            header = [c.strip() for c in line.strip().strip("|").split("|")]
            i += 2
            rows = []

            while i < n and lines[i].startswith("|"):
                rows.append([c.strip() for c in lines[i].strip().strip("|").split("|")])
                i += 1

            parts = ['<table><thead><tr>']
            for cell in header:
                parts.append(f"<th>{inline(cell)}</th>")
            parts.append("</tr></thead><tbody>")

            for row in rows:
                parts.append("<tr>")
                for cell in row:
                    parts.append(f"<td>{inline(cell)}</td>")
                parts.append("</tr>")

            parts.append("</tbody></table>")
            out.append("".join(parts))
            continue

        # --- blockquote ---------------------------------------------------
        if line.startswith("> "):
            body = []
            while i < n and lines[i].startswith("> "):
                body.append(inline(lines[i][2:]))
                i += 1
            out.append("<blockquote><p>" + " ".join(body) + "</p></blockquote>")
            continue

        # --- unordered list -----------------------------------------------
        if re.match(r"^[-*]\s+", line):
            items = []
            while i < n and re.match(r"^[-*]\s+", lines[i]):
                items.append(inline(re.sub(r"^[-*]\s+", "", lines[i])))
                i += 1
            out.append("<ul>" + "".join(f"<li>{x}</li>" for x in items) + "</ul>")
            continue

        # --- ordered list -------------------------------------------------
        if re.match(r"^\d+\.\s+", line):
            items = []
            while i < n and re.match(r"^\d+\.\s+", lines[i]):
                items.append(inline(re.sub(r"^\d+\.\s+", "", lines[i])))
                i += 1
            out.append("<ol>" + "".join(f"<li>{x}</li>" for x in items) + "</ol>")
            continue

        # --- blank / paragraph --------------------------------------------
        if line.strip() == "":
            i += 1
            continue

        para = []
        while i < n and lines[i].strip() != "" and not re.match(r"^(#{1,4}\s|[-*]\s|\d+\.\s|\||>|```|---+$|<)", lines[i]):
            para.append(inline(lines[i]))
            i += 1

        if para:
            out.append("<p>" + " ".join(para) + "</p>")
        else:
            # A line we do not recognise: keep it visible rather than drop it.
            out.append("<p>" + inline(line) + "</p>")
            i += 1

    return "\n".join(out)


CSS = """
@page { size: A4; margin: 18mm 16mm 20mm 16mm; }
@page { @bottom-center { content: counter(page); } }

:root {
    --navy: #20265B;
    --indigo: #5B63E8;
    --orange: #F28C28;
    --ink: #20243A;
    --muted: #6B7280;
    --line: #D8DCE6;
    --surface: #F7F8FC;
    --ok: #1E9B70;
    --danger: #D94B4B;
}

* { box-sizing: border-box; }

body {
    margin: 0;
    font-family: "Segoe UI", "Helvetica Neue", Arial, sans-serif;
    font-size: 10pt;
    line-height: 1.6;
    color: var(--ink);
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

h1 {
    font-size: 19pt;
    color: var(--navy);
    margin: 0 0 4mm 0;
    padding-bottom: 2mm;
    border-bottom: 2pt solid var(--navy);
    page-break-after: avoid;
}

h2 {
    font-size: 14pt;
    color: var(--navy);
    margin: 8mm 0 3mm 0;
    page-break-after: avoid;
}

h3 {
    font-size: 11.5pt;
    color: var(--ink);
    margin: 6mm 0 2mm 0;
    page-break-after: avoid;
}

h4 { font-size: 10pt; margin: 4mm 0 1.5mm 0; page-break-after: avoid; }

p { margin: 0 0 2.5mm 0; text-align: justify; }

ul, ol { margin: 0 0 3mm 0; padding-left: 6mm; }
li { margin-bottom: 1mm; }

code {
    font-family: Consolas, "Courier New", monospace;
    font-size: 8.6pt;
    background: var(--surface);
    border: 0.5pt solid var(--line);
    border-radius: 1mm;
    padding: 0.2mm 1mm;
    color: var(--navy);
}

pre.code {
    font-family: Consolas, "Courier New", monospace;
    font-size: 8pt;
    line-height: 1.45;
    background: var(--surface);
    border: 0.5pt solid var(--line);
    border-left: 2.5pt solid var(--indigo);
    border-radius: 0 1.5mm 1.5mm 0;
    padding: 3mm 4mm;
    margin: 0 0 3mm 0;
    white-space: pre-wrap;
    page-break-inside: avoid;
    color: #1a1d2e;
}

pre.code code { background: none; border: none; padding: 0; font-size: inherit; color: inherit; }

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 8.6pt;
    margin: 0 0 4mm 0;
    page-break-inside: avoid;
}

thead th {
    background: var(--navy);
    color: #fff;
    text-align: left;
    font-weight: 600;
    padding: 1.8mm 2.2mm;
    font-size: 8.2pt;
}

tbody td {
    padding: 1.5mm 2.2mm;
    border-bottom: 0.5pt solid var(--line);
    vertical-align: top;
}

tbody tr:nth-child(even) { background: var(--surface); }

blockquote {
    margin: 0 0 3mm 0;
    padding: 2mm 4mm;
    border-left: 2.5pt solid var(--orange);
    background: #FFF8F0;
    font-size: 9pt;
}

hr { border: none; border-top: 0.5pt solid var(--line); margin: 5mm 0; }

.page-break { page-break-before: always; }

svg { display: block; margin: 2mm auto 4mm auto; max-width: 100%; }

.cover-meta {
    margin: 10mm 0 0 0;
    padding: 5mm;
    border: 0.8pt solid var(--line);
    border-left: 4pt solid var(--navy);
    background: var(--surface);
    font-size: 9pt;
    line-height: 1.9;
}

.cover-meta p { margin: 0; text-align: left; }

.cover-note {
    margin: 6mm 0 0 0;
    padding: 4mm 5mm;
    background: #FFF8F0;
    border-left: 3pt solid var(--orange);
    font-size: 9pt;
}

.cover-note p { margin: 0; text-align: left; }

.closing {
    padding: 5mm;
    border: 0.8pt solid var(--line);
    border-left: 4pt solid var(--ok);
    background: #F5FBF8;
}

.closing h2 { margin-top: 0; }
"""


def main() -> int:
    md = io.open(SRC, encoding="utf-8").read()
    body = convert(md)

    page = f"""<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>NIMIE — Dokumentasi Teknis &amp; Panduan Presentasi</title>
<style>{CSS}</style>
</head>
<body>
{body}
</body>
</html>
"""

    io.open(OUT, "w", encoding="utf-8", newline="").write(page)

    tables = body.count("<table>")
    codes = body.count("<pre class=\"code")
    svgs = body.count("<svg")
    pages = body.count("page-break")

    print(f"  written {OUT}")
    print(f"  {len(page):,} bytes")
    print(f"  tables={tables}  code blocks={codes}  svg={svgs}  page breaks={pages}")
    return 0


if __name__ == "__main__":
    sys.exit(main())

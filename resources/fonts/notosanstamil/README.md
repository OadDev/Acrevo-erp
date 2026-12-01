# Noto Sans Tamil (for PDF generation)

Used by `App\Support\PdfDocument` to fix Tamil text in generated PDFs
(Tickets, Work Orders, Quotations, Reports, etc.) - mPDF's own
auto-font-switching maps Tamil to a bundled "FreeSerif" font whose Tamil
coverage is incomplete, especially in Bold, where missing glyphs render
as boxes. `PdfDocument` registers these files in place of that mapping.

## Source

Noto Sans Tamil Regular and Bold, fetched from Google Fonts
(`fonts.gstatic.com`), licensed under the SIL Open Font License (see
`OFL.txt`).

## Why these files aren't the plain Google Fonts download

The unmodified release trips an mPDF limitation: its OpenType Layout
engine throws `MpdfException: This font [freeserifB] contains
MarkGlyphSets - Not tested yet` on any GSUB/GPOS lookup that sets the
`USE_MARK_FILTERING_SET` lookup flag (bit `0x0010`), which this font's
mark-positioning lookups do. `strip_mark_filtering.py` in this directory
clears that one flag bit (and the now-unused `MarkFilteringSet` field)
on every affected lookup with `fontTools`, without touching glyphs,
substitution/positioning rules, or any other flag. Verified by rendering
sample Tamil text (plain, bold, and complex conjuncts like க்ஷ/ஸ்ரீ/ஃ)
through mPDF and inspecting the output - correct glyphs, properly
shaped, no boxes, in both weights.

To regenerate after updating the font (e.g. a newer Noto Sans Tamil
release):

```
pip install fonttools
python3 strip_mark_filtering.py NotoSansTamil-Regular.ttf NotoSansTamil-Regular.ttf
python3 strip_mark_filtering.py NotoSansTamil-Bold.ttf NotoSansTamil-Bold.ttf
```

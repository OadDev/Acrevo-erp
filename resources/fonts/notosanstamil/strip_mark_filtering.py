import sys
from fontTools.ttLib import TTFont

USE_MARK_FILTERING_SET = 0x0010

def strip(path, out_path):
    font = TTFont(path)
    cleared = 0
    for tag in ("GSUB", "GPOS"):
        if tag not in font:
            continue
        table = font[tag].table
        lookup_list = table.LookupList
        if lookup_list is None:
            continue
        for lookup in lookup_list.Lookup:
            if lookup.LookupFlag & USE_MARK_FILTERING_SET:
                lookup.LookupFlag &= ~USE_MARK_FILTERING_SET
                # MarkFilteringSet field becomes meaningless once the flag
                # clears - remove it so nothing downstream still reads it.
                if hasattr(lookup, "MarkFilteringSet"):
                    delattr(lookup, "MarkFilteringSet")
                cleared += 1
    font.save(out_path)
    print(f"{path}: cleared USE_MARK_FILTERING_SET on {cleared} lookup(s) -> {out_path}")

if __name__ == "__main__":
    strip(sys.argv[1], sys.argv[2])

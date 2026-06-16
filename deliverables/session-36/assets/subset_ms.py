from fontTools.ttLib import TTFont
from fontTools.subset import Subsetter, Options
import sys

needed = set(open('/home/_icons_final.txt').read().split())
font = TTFont('/home/_ms_full.woff2')

# reverse cmap: glyphname -> char (for ascii letters/digits/underscore)
cmap = font.getBestCmap()  # codepoint -> glyphname
g2c = {}
for cp, gn in cmap.items():
    if cp < 128:
        g2c[gn] = chr(cp)

gsub = font['GSUB'].table
kept_names = set()
kept_icon_glyphs = set()
total_ligs = 0
for lookup in gsub.LookupList.Lookup:
    for st in lookup.SubTable:
        # resolve extension
        sub = st
        if getattr(st, 'LookupType', None) == 7 and hasattr(st, 'ExtSubTable'):
            sub = st.ExtSubTable
        if sub.__class__.__name__ != 'LigatureSubst':
            continue
        new_map = {}
        for first_glyph, ligs in sub.ligatures.items():
            first_char = g2c.get(first_glyph)
            keep_list = []
            for lig in ligs:
                total_ligs += 1
                if first_char is None:
                    continue
                comp_chars = [g2c.get(g) for g in lig.Component]
                if any(c is None for c in comp_chars):
                    continue
                name = first_char + ''.join(comp_chars)
                if name in needed:
                    keep_list.append(lig)
                    kept_names.add(name)
                    kept_icon_glyphs.add(lig.LigGlyph)
            if keep_list:
                new_map[first_glyph] = keep_list
        sub.ligatures = new_map
font['GSUB'].table = gsub
print("needed:", len(needed), "matched ligatures:", len(kept_names), "icon glyphs kept:", len(kept_icon_glyphs))
missing = needed - kept_names
if missing:
    print("MISSING (no ligature in font):", sorted(missing))

# Save pruned font, then subset by letters+digits+underscore text + icon unicodes
font.save('/home/_ms_pruned.ttf')

# Build subset: keep ascii letters, digits, underscore, space + icon PUA codepoints
import string
text = string.ascii_lowercase + string.digits + '_ '
# icon codepoints: reverse from name via... we kept glyphs; also include cmap PUA for kept glyphs
icon_cps = [cp for cp, gn in cmap.items() if gn in kept_icon_glyphs]

opts = Options()
opts.flavor = 'woff2'
opts.layout_features = ['liga','calt','ccmp','rlig','dlig']
opts.desubroutinize = True
opts.name_IDs = []
opts.notdef_outline = True
ss = Subsetter(options=opts)
ss.populate(text=text, unicodes=icon_cps)
ss.subset(font)
font.flavor = 'woff2'
font.save('/home/_ms_subset.woff2')
print("done")

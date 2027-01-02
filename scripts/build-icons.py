"""
Subset Material Symbols Rounded (wght 400-500, FILL 0-1, opsz 20-24 variabel; GRAD 0) to the icons the app uses.

The full variable font is 5 MB; the subset is a few KB. Icons are addressed by codepoint
(resources/js/components/icon-codepoints.ts), not by ligature, so the font carries no letters.

Add a name to ICONS, then run:  pip install fonttools brotli && python scripts/build-icons.py
"""

import json
from pathlib import Path

from fontTools.subset import Options, Subsetter
from fontTools.ttLib import TTFont
from fontTools.varLib.instancer import instantiateVariableFont

ICONS = sorted({
    # DESIGN.md bagian 4
    'home', 'fingerprint', 'photo_camera', 'map', 'location_on', 'location_off', 'my_location', 'history',
    'description', 'calendar_month', 'menu_book', 'campaign', 'notifications', 'person', 'mosque', 'groups',
    'school', 'badge', 'fact_check', 'check', 'close', 'edit', 'download', 'upload_file', 'bar_chart',
    'dashboard', 'settings', 'event', 'manage_accounts', 'smartphone', 'manage_history', 'search',
    'filter_list', 'arrow_back', 'refresh', 'visibility', 'visibility_off', 'help', 'menu',
    'power_settings_new', 'swap_horiz', 'add', 'delete', 'person_remove', 'chevron_right', 'draw', 'undo', 'more_vert',
    # status dan dialog
    'check_circle', 'cancel', 'error', 'schedule', 'do_not_disturb_on', 'assignment', 'logout', 'lock',
    # absen kode QR
    'qr_code_2', 'qr_code_scanner',
})

# Nama ikon yang glyph-nya di font bernama lain.
GLYPH_ALIASES = {'location_on': 'place', 'smartphone': 'mobile'}

root = Path(__file__).resolve().parent.parent
font = TTFont(root / 'node_modules/material-symbols/material-symbols-rounded.woff2')
glyph_to_cp = {}
for cp, glyph in sorted(font.getBestCmap().items()):
    glyph_to_cp.setdefault(glyph, cp)
codepoints = {name: glyph_to_cp[GLYPH_ALIASES.get(name, name)] for name in ICONS if GLYPH_ALIASES.get(name, name) in glyph_to_cp}
missing = [name for name in ICONS if name not in codepoints]
if missing:
    raise SystemExit(f'Ikon tidak ada di font: {missing}')

# Sumbu wght (400 sampai 500), FILL (0 sampai 1), dan opsz (20 sampai 24) tetap variabel: ketebalan diatur per lebar layar
# dan ikon menu aktif terisi lewat CSS. GRAD dikunci 0.
font = instantiateVariableFont(font, {'GRAD': 0, 'opsz': (20, 24), 'wght': (400, 500), 'FILL': (0, 1)})
options = Options()
options.flavor = 'woff2'
options.layout_features = []
options.name_IDs = ['*']
subsetter = Subsetter(options)
subsetter.populate(unicodes=codepoints.values())
subsetter.subset(font)
out = root / 'resources/fonts/material-symbols-rounded-subset.woff2'
out.parent.mkdir(exist_ok=True)
font.flavor = 'woff2'
font.save(out)

ts = root / 'resources/js/components/icon-codepoints.ts'
ts.write_text(
    '// Dibuat oleh scripts/build-icons.py. Jangan diubah manual.\n'
    'export const iconCodepoints = '
    + json.dumps({name: cp for name, cp in codepoints.items()}, indent=4)
    + ' as const;\n\nexport type IconName = keyof typeof iconCodepoints;\n'
)
print(f'{len(codepoints)} ikon, {out.stat().st_size} byte')

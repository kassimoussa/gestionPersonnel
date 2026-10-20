@page { margin: 16mm 20mm 18mm; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 11pt; color: #111827; line-height: 1.6; }
table { border-collapse: collapse; width: 100%; table-layout: fixed; }
td { padding: 0; vertical-align: top; }
.entete td { vertical-align: top; font-size: 9.5pt; line-height: 1.4; }
.entete td.francais { text-align: left; }
.entete td.arabe { text-align: right; }
.entete td.colonne { width: 62mm; }
.entete td.fort { font-weight: bold; font-size: 10pt; }
.entete td.logo { width: 46mm; vertical-align: top; text-align: center; }
.entete td.logo img { max-width: 40mm; max-height: 30mm; }
.entete td.logo .marque { margin-top: 1mm; font-size: 15pt; font-weight: bold; letter-spacing: 0.03em; color: {{ $parametres->couleurAccent() }}; }
.entete td.separateur { height: 4mm; vertical-align: middle; }
.entete .trait { width: 22mm; height: 0; border-top: 1px solid #111827; }
.entete td.francais .trait { margin: 0 auto 0 0; }
.entete td.arabe .trait { margin: 0 0 0 auto; }
.references { margin-top: 5mm; }
.references td { font-size: 10pt; line-height: 1.5; vertical-align: top; }
.references td.colonne { width: 85mm; }
.references td.arabe { text-align: right; }
.references tr.fonction td { padding-top: 2mm; font-weight: bold; }
h1 { font-size: 13pt; text-align: center; text-decoration: underline; margin: 12mm 0 10mm; letter-spacing: 0.02em; }
p { margin: 0 0 5mm; text-align: justify; }
.nom { font-weight: bold; }
.signature { margin-top: 14mm; text-align: right; }
.signature .bloc-signataire { display: inline-block; text-align: center; font-weight: bold; text-decoration: underline; }
.signature .espace { height: 38mm; }
.pied { position: fixed; bottom: 0; left: 0; right: 0; border-top: 1px solid #111827; padding-top: 2mm; color: #111827; font-size: 8.5pt; text-align: center; white-space: pre-line; }

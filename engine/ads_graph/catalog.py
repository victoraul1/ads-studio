"""Strict CSV loader, including the owner's padded export with unquoted commas."""
import csv
import json
import re
import unicodedata
from pathlib import Path

HEADERS = ['Workflow', 'Personaje', 'Referencia_Animada_Pinterest', 'Duracion', 'Tipografia', 'Voz', 'Agente1_Intake', 'Agente2_Estilo', 'Agente3_Creativo', 'Agente4_Validador', 'Agente5_Ensamblador', 'Modelo_Creativo', 'Modelo_Validador', 'Modelo_Intake_Ensamblador', 'Output_Principal', 'Instrucciones_Codex']

def load_csv(path):
    result, seen = [], set()
    with open(path, encoding='utf-8-sig', newline='') as stream:
        rows = csv.reader(stream)
        header = next(rows)
        if header[:16] != HEADERS:
            raise ValueError('CSV must retain the documented 16 column headers.')
        for number, raw in enumerate(rows, 2):
            if not any(raw):
                continue
            row = list(raw)
            while row and not row[-1]:
                row.pop()
            if len(row) != 16:
                durations = [i for i, v in enumerate(row) if re.fullmatch(r'40\s*-\s*50s', v.strip())]
                if len(durations) != 1:
                    raise ValueError(f'Row {number}: ambiguous duration. Quote comma-containing fields.')
                d = durations[0]
                intake = next((i for i in range(d+3, len(row)) if re.match(r'^(Valida|Intake)', row[i])), None)
                if intake is None:
                    raise ValueError(f'Row {number}: cannot locate Intake instructions.')
                row = row[:2] + [', '.join(row[2:d]), row[d], row[d+1], ', '.join(row[d+2:intake])] + row[intake:]
            if len(row) != 16 or not all(v.strip() for v in row):
                raise ValueError(f'Row {number}: expected 16 nonempty fields; got {len(row)}.')
            data = dict(zip(HEADERS, row))
            slug = re.sub(r'[^a-z0-9]+', '-', unicodedata.normalize('NFKD', row[0]).encode('ascii', 'ignore').decode().lower()).strip('-')
            if slug in seen:
                raise ValueError(f'Duplicate workflow: {slug}')
            seen.add(slug)
            if row[3] != '40-50s':
                raise ValueError(f'Row {number}: duration must be 40-50s.')
            result.append({'slug': slug, 'name': row[0], 'character': row[1], 'animation': row[2], 'duration_min': 40, 'duration_max': 50, 'typography': row[4], 'voice': row[5], 'agents': dict(zip(['intake', 'style', 'creative', 'validator', 'assembler'], row[6:11])), 'recommended_models': dict(zip(['creative', 'validator', 'intake_assembler'], row[11:14])), 'output': row[14], 'notes': row[15], 'source': data})
    return result

if __name__ == '__main__':
    import sys
    print(json.dumps(load_csv(sys.argv[1]), ensure_ascii=False))

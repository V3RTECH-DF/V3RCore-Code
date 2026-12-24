"""Executa o SQL do FakeWpdb num SQLite em memória: uma linha JSON por comando."""

import json
import sqlite3
import sys

db = sqlite3.connect(":memory:", isolation_level=None)
db.row_factory = sqlite3.Row

for line in sys.stdin:
    try:
        cursor = db.execute(json.loads(line))
        answer = {
            "rows": [dict(row) for row in cursor.fetchall()],
            "affected": cursor.rowcount,
            "id": cursor.lastrowid,
            "error": "",
        }
    except sqlite3.Error as error:
        answer = {"rows": [], "affected": 0, "id": 0, "error": str(error)}
    print(json.dumps(answer), flush=True)

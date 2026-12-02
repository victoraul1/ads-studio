"""Private filesystem protocol: one directory per immutable run, credentials via environment."""
import json
import os
import sys
import time
from pathlib import Path
from langgraph.checkpoint.sqlite import SqliteSaver
from .graph import build_graph
from .providers import Providers, EngineError, atomic_json


def run(directory):
    directory = Path(directory).resolve()
    if os.environ.get('ADS_GENERATION_ENABLED', '').lower() not in ('true', '1'):
        raise EngineError('Generation is disabled. Configure credentials and explicitly enable generation first.')
    data = json.loads((directory / 'input.json').read_text())
    providers = Providers(directory)
    events = []
    active = None
    def save_progress(node):
        atomic_json(directory / 'progress.json', {'node': node, 'stages': events})
    def finish_stage(status='complete'):
        if events and events[-1]['status'] == 'running':
            events[-1].update(status=status, elapsed=round(time.monotonic() - active, 2))
    def progress(node):
        nonlocal active
        finish_stage()
        active = time.monotonic()
        events.append({'name': node, 'started_at': time.time(), 'status': 'running', 'elapsed': 0})
        save_progress(node)
    with SqliteSaver.from_conn_string(str(directory / 'checkpoints.sqlite')) as checkpoint:
        graph = build_graph(providers, checkpoint, progress)
        config = {'configurable': {'thread_id': directory.name}, 'recursion_limit': 18}
        previous = graph.get_state(config)
        try:
            result = graph.invoke(None if previous.values else data, config)
        except Exception:
            finish_stage('failed')
            save_progress(events[-1]['name'] if events else 'Stopped')
            raise
        finish_stage('complete' if result['status'] == 'complete' else 'attention')
        save_progress(events[-1]['name'] if events else 'Complete')
        atomic_json(directory / 'result.json', result)
    return result

if __name__ == '__main__':
    try:
        run(sys.argv[1])
    except Exception as exc:
        message = str(exc) if isinstance(exc, EngineError) else 'The engine stopped unexpectedly. Check the run configuration and resume from its checkpoint.'
        atomic_json(Path(sys.argv[1]) / 'error.json', {'message': message, 'type': type(exc).__name__})
        sys.exit(1)

import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

import httpx
from ads_graph.providers import Providers, EngineError
from ads_graph.reference import sample_frames


class ReferenceTests(unittest.TestCase):
    def test_real_frames_reach_each_provider_and_analysis_is_cached(self):
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ, {'ANTHROPIC_API_KEY': 'test', 'OPENAI_API_KEY': 'test', 'XAI_API_KEY': 'test'}):
            video = Path(directory) / 'reference-video'
            subprocess.run(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'testsrc=size=320x240:rate=10:duration=2', '-pix_fmt', 'yuv420p', '-f', 'mp4', str(video)], check=True, capture_output=True)
            requests = []
            result = {'usable': True, 'animation': 'Observed geometric shapes', 'typography': 'Suggested bold sans', 'observations': ['Color bars'], 'limitations': 'Sparse frames, no audio.'}
            def respond(request):
                body = json.loads(request.content)
                requests.append(body)
                if request.url.host == 'api.anthropic.com':
                    return httpx.Response(200, json={'content': [{'type': 'text', 'text': json.dumps(result)}]})
                return httpx.Response(200, json={'output': [{'content': [{'type': 'output_text', 'text': json.dumps(result)}]}]})
            providers = Providers(directory, httpx.MockTransport(respond))
            for index, name in enumerate(['anthropic', 'openai', 'grok']):
                selection = {'provider': name, 'model': 'test-vision'}
                reference = {'mime': 'video/mp4', 'asset_id': 7, 'name': 'owner.mp4'}
                saved = providers.analyze_reference(selection, reference)
                self.assertEqual(saved['animation'], result['animation'])
                self.assertEqual(saved['source_asset_id'], 7)
                self.assertEqual(len(saved['sampled_seconds']), 8)
                self.assertEqual(providers.analyze_reference(selection, reference), saved)
                self.assertEqual(len(requests), index + 1)
                content = requests[-1]['messages'][0]['content'] if name == 'anthropic' else requests[-1]['input'][0]['content']
                images = [block for block in content if block['type'] in ['image', 'input_image']]
                self.assertEqual(len(images), 8)
                encoded = images[0]['source']['data'] if name == 'anthropic' else images[0]['image_url'].split(',')[1]
                self.assertTrue(encoded.startswith('/9j/'))
            self.assertNotIn('/9j/', (Path(directory) / 'usage.jsonl').read_text())
            self.assertFalse(list(Path(directory).glob('reference-frames-*')))

    def test_invalid_media_and_excess_duration_do_not_reach_provider(self):
        with tempfile.TemporaryDirectory() as directory:
            video = Path(directory) / 'reference-video'
            video.write_bytes(b'invalid media')
            with self.assertRaises(EngineError):
                sample_frames(video, 'video/mp4')
            with self.assertRaises(EngineError):
                sample_frames(video, 'application/x-mpegURL')
            probe = json.dumps({'format': {'duration': 1801}, 'streams': [{'width': 100, 'height': 100}]}).encode()
            with patch('ads_graph.reference.command', return_value=probe), self.assertRaisesRegex(EngineError, '30 minutes'):
                sample_frames(video, 'video/mp4')

    def test_unusable_analysis_is_not_cached(self):
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ, {'OPENAI_API_KEY': 'test'}):
            (Path(directory) / 'reference-video').write_bytes(b'video')
            providers = Providers(directory, httpx.MockTransport(lambda request: httpx.Response(200, json={'output': [{'content': [{'type': 'output_text', 'text': '{"usable":false}'}]}]})))
            with patch('ads_graph.reference.sample_frames', return_value=(1, [{'seconds': .5, 'data': 'fixture'}])), self.assertRaisesRegex(EngineError, 'usable animation'):
                providers.analyze_reference({'provider': 'openai', 'model': 'test'}, {'mime': 'video/mp4'})
            self.assertFalse((Path(directory) / 'reference-analysis.json').exists())

import base64
import copy
import json
import io
import wave
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import httpx
from langgraph.checkpoint.sqlite import SqliteSaver
from ads_graph.catalog import load_csv
from ads_graph.graph import build_graph
from ads_graph.providers import Providers, EngineError

ROOT = Path(__file__).resolve().parents[2]
COPY = 'See the details. Find your style. Choose a finish. Make it yours. Explore our range.'

def audio(duration=45):
    n=len(COPY)
    return {'file':'audio.mp4','duration':duration,'alignment':{'characters':list(COPY),'character_start_times_seconds':[i*44/n for i in range(n)],'character_end_times_seconds':[(i+1)*44/n for i in range(n)]}}

def state():
    return {'workflow':load_csv(ROOT/'workflows/workflows.csv')[3], 'brief':'A reusable bottle in five colors.', 'target':'Adults in California', 'language':'English', 'assets':[{'id':i,'kind':'product','name':f'{i}.png'} for i in range(1,6)]+[{'id':6,'kind':'reference','name':'reference.mp4'}], 'models':{role:{'provider':'anthropic','model':'test-model'} for role in ['intake','creative','validator','assembler']}, 'voice_id':'fixture-voice'}

class FakeProviders:
    def __init__(self, failures=0, seconds=45):
        self.calls=[]; self.failures=failures; self.seconds=seconds; self.fail_assembly=False
    def generate(self, role, selection, instructions, data):
        self.calls.append(role)
        if role=='intake': return {'product_summary':'A bottle','audience_summary':'Adults'}
        if role=='creative': return {'concept':'Show the bottle in five colors.','copy':COPY}
        if role=='validator':
            return {'copy': data['copy'], 'review_notes': 'Consider a stronger hook.'}
        if role=='timing': return {'copy': 'Explore our range.'}
        if self.fail_assembly: raise EngineError('Temporary test failure')
        return {'shots':[{'shot':s['shot'],'visual':'Show the supplied product.','on_screen_text':''} for s in data['timed_slots']]}
    def audio(self, text, voice_id):
        self.calls.append('audio'); return audio(self.seconds)

class EngineTests(unittest.TestCase):
    def test_catalog_preserves_fourteen_original_rows_and_owner_approved_construction_override(self):
        raw=load_csv(ROOT/'workflows/source-original.csv'); normalized=load_csv(ROOT/'workflows/workflows.csv')
        self.assertEqual(raw[1:],normalized[1:]); self.assertEqual(len(raw),15); self.assertEqual(len(normalized),15)
        for key in ['slug','name','character','voice','duration_min','duration_max']:
            self.assertEqual(raw[0][key],normalized[0][key])
        self.assertIn('Quicksand 600',normalized[0]['typography'])
        self.assertIn('Outfit 700/800',normalized[0]['typography'])
        self.assertIn('referencia1.mov',normalized[0]['animation'])
        self.assertIn('PALETA VARIABLE',normalized[0]['animation'])
        self.assertEqual(raw[4]['voice'],'Voz neutra, precisa y moderna')
        self.assertIn('architectural typography animation)',raw[0]['animation'])
        self.assertEqual(raw[-1]['name'],'Travel / Hospitality')
    def test_construction_animation_and_product_palette_reach_agents_and_final_prompt(self):
        class RecordingProviders(FakeProviders):
            def __init__(self):
                super().__init__()
                self.inputs={}
            def generate(self,role,selection,instructions,data):
                self.inputs[role]=copy.deepcopy(data)
                return super().generate(role,selection,instructions,data)
        data=state()
        data['workflow']=load_csv(ROOT/'workflows/workflows.csv')[0]
        providers=RecordingProviders()
        result=build_graph(providers).invoke(data)
        self.assertEqual(result['status'],'complete')
        for role,key in [('creative','fixed_style'),('validator','style'),('assembler','fixed_style')]:
            animation=providers.inputs[role][key]['animation']
            self.assertIn('referencia1.mov',animation)
            self.assertIn('PALETA VARIABLE',animation)
            self.assertIn('fotos del producto',animation)
            for requirement in ['Line-Draw Kinetic', '1080x1920', '30 fps', 'stroke-dashoffset', '0.3–0.4 s', 'x=60–930', 'y=250–1500', 'last 1 s still', 'examples only']:
                self.assertIn(requirement,animation)
        self.assertIn('referencia1.mov',result['deliverable']['prompt'])
        self.assertIn('PALETA VARIABLE',result['deliverable']['prompt'])
        self.assertIn('audio.mp4',result['deliverable']['prompt'])

    def test_workflow_default_skips_reference_analysis_and_uploaded_override_reaches_all_agents(self):
        class ReferenceProviders(FakeProviders):
            def __init__(self):
                super().__init__()
                self.inputs = {}
            def analyze_reference(self, selection, reference):
                self.calls.append('reference_analysis')
                return {'animation': 'Custom observed animation', 'typography': 'Custom observed type'}
            def generate(self, role, selection, instructions, data):
                self.inputs[role] = copy.deepcopy(data)
                return super().generate(role, selection, instructions, data)
        default = state()
        default['animation_reference'] = {'source': 'workflow'}
        default['assets'] = [asset for asset in default['assets'] if asset['kind'] != 'reference']
        providers = ReferenceProviders()
        result = build_graph(providers).invoke(default)
        self.assertEqual(result['status'], 'complete')
        self.assertNotIn('reference_analysis', providers.calls)
        self.assertEqual(result['style']['animation'], default['workflow']['animation'])
        custom = state()
        custom['animation_reference'] = {'source': 'uploaded', 'asset_id': 6}
        providers = ReferenceProviders()
        result = build_graph(providers).invoke(custom)
        self.assertEqual(providers.calls.count('reference_analysis'), 1)
        for role, key in [('creative', 'fixed_style'), ('validator', 'style'), ('assembler', 'fixed_style')]:
            self.assertEqual(providers.inputs[role][key]['animation'], 'Custom observed animation')
            self.assertEqual(providers.inputs[role][key]['typography'], 'Custom observed type')
        self.assertEqual(result['style']['character'], custom['workflow']['character'])
        self.assertEqual(result['style']['voice'], custom['workflow']['voice'])
        self.assertIn('Custom observed animation', result['deliverable']['prompt'])
        revision = custom | {key: result[key] for key in ['style', 'concept', 'copy', 'copy_id']}
        revision['copy_revision'] = True
        resumed = ReferenceProviders()
        self.assertEqual(build_graph(resumed).invoke(revision)['style'], result['style'])
        self.assertNotIn('reference_analysis', resumed.calls)

    def test_project_character_override_reaches_style_and_prompt_without_changing_voice_or_animation(self):
        data = state()
        data['character_reference'] = {'source': 'uploaded'}
        data['workflow']['character'] = 'Use the uploaded character PNGs instead of the default character.'
        result = build_graph(FakeProviders()).invoke(data)
        self.assertEqual(result['style']['character_reference']['source'], 'uploaded')
        self.assertEqual(result['style']['character'], data['workflow']['character'])
        self.assertEqual(result['style']['animation'], data['workflow']['animation'])
        self.assertEqual(result['style']['voice'], data['workflow']['voice'])
        self.assertIn('attached project character replaces the default', result['deliverable']['prompt'])

    def test_cli_records_stage_durations_and_completion_without_live_providers(self):
        from ads_graph.cli import run
        with tempfile.TemporaryDirectory() as directory:
            Path(directory, 'input.json').write_text(json.dumps(state()))
            with patch.dict(os.environ, {'ADS_GENERATION_ENABLED': 'true'}), patch('ads_graph.cli.Providers', return_value=FakeProviders()):
                result = run(directory)
            progress = json.loads(Path(directory, 'progress.json').read_text())
            self.assertEqual(result['status'], 'complete')
            self.assertEqual([stage['name'] for stage in progress['stages']], ['Intake', 'Style', 'Creative', 'Script polish', 'Audio · ElevenLabs', 'Assembler'])
            self.assertTrue(all(stage['status'] == 'complete' and stage['elapsed'] >= 0 for stage in progress['stages']))

    def test_all_workflows_export_named_attachments_without_internal_paths(self):
        for workflow in load_csv(ROOT/'workflows/workflows.csv'):
            with self.subTest(workflow=workflow['slug']):
                data = state()
                data['workflow'] = workflow
                data['assets'][0].update(url='/studio/assets/1', path='/var/www/private/product.png')
                result = build_graph(FakeProviders()).invoke(data)
                prompt = result['deliverable']['prompt']
                self.assertIn('ATTACHMENTS IN THIS CHAT:', prompt)
                self.assertIn('1.png', prompt)
                self.assertNotIn('/studio/assets/', prompt)
                self.assertNotIn('/var/www/', prompt)
                self.assertNotIn('url', result['deliverable']['assets'][0])
                self.assertEqual(result['style']['animation'], workflow['animation'])
                self.assertEqual(result['style']['voice'], workflow['voice'])

    def test_failed_reference_analysis_stops_before_creative_and_audio(self):
        class BrokenReference(FakeProviders):
            def analyze_reference(self, selection, reference):
                raise EngineError('Reference cannot be analyzed')
        data = state()
        data['animation_reference'] = {'source': 'uploaded', 'asset_id': 6}
        providers = BrokenReference()
        with self.assertRaisesRegex(EngineError, 'Reference cannot be analyzed'):
            build_graph(providers).invoke(data)
        self.assertEqual(providers.calls, ['intake'])

    def test_one_to_five_product_images_can_be_reused_across_storyboard_shots(self):
        for count in [0, 1, 5, 6]:
            with self.subTest(count=count):
                data = state()
                data['assets'] = [{'id': i, 'kind': 'product', 'name': f'{i}.png'} for i in range(1, count + 1)]
                providers = FakeProviders()
                result = build_graph(providers).invoke(data)
                if count in [1, 5]:
                    self.assertEqual(result['status'], 'complete')
                    shots = result['deliverable']['storyboard']
                    self.assertGreaterEqual(len(shots), 5)
                    self.assertEqual({asset for shot in shots for asset in shot['asset_ids']}, set(range(1, count + 1)))
                else:
                    self.assertEqual(result['status'], 'needs_input')
                    self.assertIn('1–5 product images', result['questions'][0])
                    self.assertEqual(providers.calls, [])

    def test_incomplete_intake_asks_at_most_three_questions_without_provider_calls(self):
        providers=FakeProviders(); data=state(); data.update(brief='',target='',assets=[])
        result=build_graph(providers).invoke(data)
        self.assertEqual(result['status'],'needs_input'); self.assertEqual(len(result['questions']),3); self.assertEqual(providers.calls,[])
    def test_script_preparation_runs_once_then_audio_precedes_assembly_and_every_asset_has_slot(self):
        providers=FakeProviders(failures=1); result=build_graph(providers).invoke(state())
        self.assertEqual(providers.calls,['intake','creative','validator','audio','assembler'])
        self.assertEqual(result['status'],'complete'); shots=result['deliverable']['storyboard']
        self.assertEqual(shots[0]['start'],0); self.assertEqual(shots[-1]['end'],45)
        self.assertEqual({a for shot in shots for a in shot['asset_ids']},{1,2,3,4,5})
        self.assertTrue(all(a['end']==b['start'] for a,b in zip(shots,shots[1:])))
        self.assertIn(result['copy_id'],result['deliverable']['prompt']); self.assertEqual(result['style']['character'],state()['workflow']['character'])
    def test_storyboard_selects_supplied_poses_and_rejects_invalid_character_ids(self):
        class PoseProviders(FakeProviders):
            selected = 7
            def generate(self, role, selection, instructions, data):
                result = super().generate(role, selection, instructions, data)
                if role == 'assembler':
                    for shot in result['shots']:
                        shot['character_asset_id'] = self.selected if shot['shot'] == 1 else None
                return result
        data = state()
        data['assets'].append({'id':7, 'kind':'character', 'name':'thinking.png', 'pose':'thinking', 'suggested_use':'Hook'})
        providers = PoseProviders()
        result = build_graph(providers).invoke(data)
        self.assertEqual(result['deliverable']['storyboard'][0]['character_asset_id'], 7)
        self.assertIsNone(result['deliverable']['storyboard'][1]['character_asset_id'])
        self.assertIn('thinking.png', result['deliverable']['prompt'])
        self.assertEqual(result['deliverable']['storyboard'][0]['asset_ids'], [1])
        for invalid in [1, 999, '7', True]:
            with self.subTest(invalid=invalid):
                providers = PoseProviders()
                providers.selected = invalid
                with self.assertRaisesRegex(EngineError, 'invalid character pose'):
                    build_graph(providers).invoke(data)

    def test_footage_selection_reaches_prompt_and_rejects_reference_or_unknown_ids(self):
        class FootageProviders(FakeProviders):
            selected = [7]
            def generate(self, role, selection, instructions, data):
                result = super().generate(role, selection, instructions, data)
                if role == 'assembler':
                    for shot in result['shots']:
                        shot['footage_asset_ids'] = self.selected if shot['shot'] == 1 else []
                return result
        data = state()
        data['assets'] += [{'id': 7, 'kind': 'footage', 'name': 'takeoff.mp4'}, {'id': 8, 'kind': 'footage', 'name': 'landing.mov'}]
        result = build_graph(FootageProviders()).invoke(data)
        self.assertEqual(result['deliverable']['storyboard'][0]['footage_asset_ids'], [7])
        self.assertEqual(result['deliverable']['storyboard'][1]['footage_asset_ids'], [])
        self.assertIn('landing.mov', result['deliverable']['prompt'])
        self.assertIn('ACTUAL FOOTAGE:', result['deliverable']['prompt'])
        self.assertIn('not video analysis', result['deliverable']['prompt'])
        for invalid in [[6], [1], [999], ['7'], [True], None, '7']:
            with self.subTest(invalid=invalid):
                provider = FootageProviders()
                provider.selected = invalid
                with self.assertRaisesRegex(EngineError, 'invalid footage'):
                    build_graph(provider).invoke(data)

    def test_polished_script_reaches_audio_and_prompt_without_approval_gate(self):
        class PolishingProviders(FakeProviders):
            def generate(self, role, selection, instructions, data):
                result = super().generate(role, selection, instructions, data)
                if role == 'validator':
                    result['copy'] = COPY + ' Pick yours today.'
                return result
            def audio(self, text, voice_id):
                self.spoken = text
                return super().audio(text, voice_id)
        providers = PolishingProviders()
        result = build_graph(providers).invoke(state())
        self.assertEqual(result['status'], 'complete')
        self.assertEqual(providers.spoken, result['copy'])
        self.assertIn('Pick yours today.', result['deliverable']['prompt'])
        self.assertEqual(result['deliverable']['voiceover_text'], result['copy'])
        self.assertEqual(providers.calls.count('creative'), 1)
        self.assertEqual(providers.calls.count('validator'), 1)
        self.assertTrue(result['validation']['advisory'])

    def test_edited_copy_skips_intake_style_creative_and_is_not_rewritten(self):
        original=build_graph(FakeProviders()).invoke(state()); data=state() | {key:original[key] for key in ['style','concept','copy','copy_id']};data['copy_revision']=True
        class RewritingProvider(FakeProviders):
            def generate(self, role, selection, instructions, data):
                result = super().generate(role, selection, instructions, data)
                if role == 'validator': result['copy'] = 'An unwanted rewrite'
                return result
        providers=RewritingProvider();result=build_graph(providers).invoke(data)
        self.assertEqual(providers.calls,['validator','audio','assembler']);self.assertEqual(result['copy'],COPY)
        self.assertEqual(result['status'],'complete')

    def test_audio_over_fifty_seconds_gets_one_shortening_attempt_and_cannot_complete(self):
        providers = FakeProviders(seconds=56)
        result = build_graph(providers).invoke(state())
        self.assertEqual(result['status'], 'needs_timing_revision')
        self.assertNotIn('assembler', providers.calls)
        self.assertEqual(providers.calls.count('timing'), 1)
        self.assertEqual(providers.calls.count('audio'), 2)
        self.assertNotIn('deliverable', result)

    def test_shortened_script_and_measured_audio_reach_the_same_final_prompt(self):
        class ShorterAudio(FakeProviders):
            def audio(self, text, voice_id):
                self.seconds = 56 if text == COPY else 46
                return super().audio(text, voice_id)
        providers = ShorterAudio()
        result = build_graph(providers).invoke(state())
        self.assertEqual(result['status'], 'complete')
        self.assertEqual(result['copy'], 'Explore our range.')
        self.assertEqual(result['deliverable']['voiceover_text'], result['copy'])
        self.assertEqual(result['deliverable']['audio_duration'], 46)
        self.assertIn('46.000s', result['deliverable']['prompt'])
        self.assertEqual(providers.calls.count('timing'), 1)

    def test_exactly_fifty_seconds_needs_no_extra_paid_generation(self):
        providers = FakeProviders(seconds=50)
        result = build_graph(providers).invoke(state())
        self.assertEqual(result['status'], 'complete')
        self.assertNotIn('timing', providers.calls)
        self.assertEqual(providers.calls.count('audio'), 1)

    def test_all_fifteen_workflows_use_configured_style_without_reference_upload(self):
        for workflow in load_csv(ROOT/'workflows/workflows.csv'):
            with self.subTest(workflow=workflow['slug']):
                data=state();data['workflow']=workflow
                data['assets']=[a for a in data['assets'] if a['kind'] != 'reference']
                result=build_graph(FakeProviders()).invoke(data)
                self.assertEqual(result['status'],'complete')
                self.assertEqual(result['style']['animation'],workflow['animation'])
                self.assertEqual(result['style']['typography'],workflow['typography'])
                self.assertEqual(result['style']['animation_reference']['source'],'workflow')

    def test_sqlite_checkpoint_resumes_after_assembly_failure_without_regenerating_copy(self):
        with tempfile.TemporaryDirectory() as directory:
            providers=FakeProviders();providers.fail_assembly=True
            config={'configurable':{'thread_id':'fixture'}}
            with SqliteSaver.from_conn_string(str(Path(directory)/'checkpoints.sqlite')) as saver:
                graph=build_graph(providers,saver)
                with self.assertRaises(EngineError):graph.invoke(state(),config)
            providers.fail_assembly=False
            with SqliteSaver.from_conn_string(str(Path(directory)/'checkpoints.sqlite')) as saver:
                result=build_graph(providers,saver).invoke(None,config)
            self.assertEqual(result['status'],'complete'); self.assertEqual(providers.calls.count('creative'),1);self.assertEqual(providers.calls.count('validator'),1)
    def test_each_provider_uses_its_authenticated_endpoint_and_records_usage(self):
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ,{'OPENAI_API_KEY':'test-openai','ANTHROPIC_API_KEY':'test-anthropic','XAI_API_KEY':'test-grok'}):
            requests=[]
            def handle(request):
                requests.append(request)
                if 'anthropic.com' in str(request.url): return httpx.Response(200,json={'id':'a','content':[{'type':'text','text':'{"ok":true}'}],'usage':{'input_tokens':7}})
                return httpx.Response(200,json={'id':'r','output':[{'type':'reasoning'},{'type':'message','content':[{'type':'output_text','text':'{"ok":true}'}]}],'usage':{'input_tokens':9}})
            provider=Providers(directory,httpx.MockTransport(handle))
            for name in ['anthropic','openai','grok']:
                self.assertEqual(provider.generate('creative',{'provider':name,'model':'fixture'},'Instructions',{'brief':'Facts'}),{'ok':True})
            self.assertEqual([r.url.host for r in requests],['api.anthropic.com','api.openai.com','api.x.ai'])
            self.assertEqual(requests[0].headers['x-api-key'],'test-anthropic');self.assertEqual(requests[2].headers['authorization'],'Bearer test-grok')
            self.assertFalse(json.loads(requests[1].content)['store']);self.assertEqual(len((Path(directory)/'usage.jsonl').read_text().splitlines()),3)
    def test_truncated_responses_are_reported_without_accepting_partial_output(self):
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ, {'ANTHROPIC_API_KEY': 'test', 'OPENAI_API_KEY': 'test'}):
            for name in ['anthropic', 'openai']:
                def respond(request):
                    if name == 'anthropic':
                        self.assertEqual(json.loads(request.content)['max_tokens'], 16000)
                        return httpx.Response(200, json={'stop_reason': 'max_tokens', 'content': [{'type': 'text', 'text': '{"ok":true}'}]})
                    return httpx.Response(200, json={'status': 'incomplete', 'output': [{'content': [{'type': 'output_text', 'text': '{"ok":true}'}]}]})
                provider = Providers(directory, httpx.MockTransport(respond))
                with self.assertRaisesRegex(EngineError, 'cut off'):
                    provider.generate('creative', {'provider': name, 'model': 'test'}, '', {})
            logs = [json.loads(line) for line in (Path(directory) / 'usage.jsonl').read_text().splitlines()]
            self.assertEqual(logs[0]['stop_reason'], 'max_tokens')
            self.assertEqual(logs[1]['status'], 'incomplete')

    def test_bad_json_and_http_failure_do_not_expose_keys_or_response_bodies(self):
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ,{'OPENAI_API_KEY':'secret'}):
            for status,body in [(401,{'error':'secret'}),(200,{'output':[]})]:
                provider=Providers(directory,httpx.MockTransport(lambda r:httpx.Response(status,json=body)))
                with self.assertRaises(EngineError) as raised:provider.generate('creative',{'provider':'openai','model':'fixture'},'',{})
                self.assertNotIn('secret',str(raised.exception))
    def test_uploaded_voiceover_skips_tts_and_script_rewriting_and_preserves_style(self):
        class UploadedProviders(FakeProviders):
            def uploaded_audio(self, language):
                self.calls.append('uploaded_audio')
                return audio(75) | {'transcript': COPY, 'timing_note': 'Verify automatic transcript against recording.'}
        data = state() | {'audio_source': 'uploaded'}
        data['workflow']['duration_max'] = 30
        providers = UploadedProviders()
        result = build_graph(providers).invoke(data)
        self.assertEqual(result['status'], 'complete')
        self.assertEqual(result['copy'], COPY)
        self.assertEqual(result['style']['animation'], data['workflow']['animation'])
        self.assertIn('supplied voiceover', result['style']['voice'])
        self.assertNotIn('audio', providers.calls)
        self.assertNotIn('validator', providers.calls)
        self.assertIn('Verify automatic transcript', result['deliverable']['prompt'])
        self.assertEqual(result['style']['duration_max'], 75)
        self.assertIn('75.000s', result['deliverable']['prompt'])
        with patch.object(providers, 'uploaded_audio', return_value=audio(91) | {'transcript': COPY}):
            with self.assertRaisesRegex(EngineError, '90 seconds'):
                build_graph(providers).invoke(data)
        self.assertNotIn('timing', providers.calls)

    def test_uploaded_audio_converts_and_transcribes_once_and_preserves_original(self):
        calls = []
        buffer = io.BytesIO()
        with wave.open(buffer, 'wb') as recording:
            recording.setparams((1, 2, 8000, 0, 'NONE', 'not compressed'))
            recording.writeframes(b'\0' * 75 * 8000 * 2)
        original = buffer.getvalue()
        def handle(request):
            calls.append(request)
            self.assertEqual(str(request.url), 'https://api.openai.com/v1/audio/transcriptions')
            self.assertIn(b'whisper-1', request.content)
            return httpx.Response(200, json={'words': [{'word': 'Try', 'start': 1, 'end': 2}, {'word': 'it.', 'start': 3, 'end': 4}]})
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ, {'OPENAI_API_KEY': 'test', 'ELEVENLABS_API_KEY': ''}):
            source = Path(directory)/'uploaded-voiceover'
            source.write_bytes(original)
            provider = Providers(directory, httpx.MockTransport(handle))
            result = provider.uploaded_audio('English')
            self.assertEqual(result['transcript'], 'Try it.')
            self.assertAlmostEqual(result['duration'], 75, delta=.15)
            self.assertEqual(provider.uploaded_audio('English'), result)
            (Path(directory)/'audio.mp4').unlink()
            provider.uploaded_audio('English')
            self.assertEqual(len(calls), 1)
            self.assertEqual(source.read_bytes(), original)
            logs = (Path(directory)/'usage.jsonl').read_text().splitlines()
            self.assertEqual(len(logs), 1)
            self.assertEqual(json.loads(logs[0])['role'], 'transcription')

    def test_uploaded_audio_rejects_no_speech_without_generating_a_voice(self):
        original = (Path(__file__).parent/'fixtures/silence-45s.mp3').read_bytes()
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ, {'OPENAI_API_KEY': 'test'}):
            (Path(directory)/'uploaded-voiceover').write_bytes(original)
            provider = Providers(directory, httpx.MockTransport(lambda request: httpx.Response(200, json={'words': []})))
            with self.assertRaisesRegex(EngineError, 'clear spoken voiceover'):
                provider.uploaded_audio('English')
            self.assertFalse((Path(directory)/'uploaded-audio.json').exists())

    def test_real_mp3_duration_and_tts_cache_avoid_duplicate_audio_charge(self):
        calls=[]
        payload=audio()['alignment']
        encoded=base64.b64encode((Path(__file__).parent/'fixtures/silence-45s.mp3').read_bytes()).decode()
        def handle(request):calls.append(request);return httpx.Response(200,json={'audio_base64':encoded,'alignment':payload})
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ,{'ELEVENLABS_API_KEY':'test'}):
            provider=Providers(directory,httpx.MockTransport(handle));first=provider.audio(COPY,'voice');second=provider.audio(COPY,'voice')
            self.assertEqual(first,second);self.assertEqual(len(calls),1);self.assertAlmostEqual(first['duration'],45,delta=.15)
            self.assertTrue((Path(directory)/'audio.mp3').exists())
            self.assertEqual(first['file'], 'audio.mp4')
            import subprocess
            streams=json.loads(subprocess.check_output(['ffprobe','-v','error','-show_streams','-of','json',str(Path(directory)/'audio.mp4')]))['streams']
            self.assertEqual([(stream['codec_type'],stream['codec_name']) for stream in streams],[('audio','aac')])
            (Path(directory)/'audio.mp4').unlink()
            provider.audio(COPY,'voice')
            self.assertEqual(len(calls),1)

    def test_failed_mp4_packaging_can_resume_without_another_tts_request(self):
        payload=audio()['alignment']
        encoded=base64.b64encode((Path(__file__).parent/'fixtures/silence-45s.mp3').read_bytes()).decode()
        calls=[]
        def handle(request):
            calls.append(request)
            return httpx.Response(200,json={'audio_base64':encoded,'alignment':payload})
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ,{'ELEVENLABS_API_KEY':'test'}):
            provider=Providers(directory,httpx.MockTransport(handle))
            with patch('ads_graph.providers.shutil.which',return_value=None):
                with self.assertRaisesRegex(EngineError,'FFmpeg is needed'):
                    provider.audio(COPY,'voice')
            self.assertTrue((Path(directory)/'audio.json').exists())
            result=provider.audio(COPY,'voice')
            self.assertEqual(result['file'],'audio.mp4')
            self.assertEqual(len(calls),1)

if __name__=='__main__':unittest.main()

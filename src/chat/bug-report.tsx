/**
 * "Report a bug": build a redacted Markdown report the person reviews, edits
 * and then copies or downloads. Nothing is sent anywhere by this component or
 * by the route it calls; sharing the report is the person's own step.
 */
import { useEffect, useState } from '@wordpress/element';
import { Button, CheckboxControl, Modal, Notice, Spinner } from '@wordpress/components';

export type BugReportTurn = {
	id: string;
	role: string;
	content: string;
};

const DEFAULT_TURNS = 6;
const MAX_TURNS = 20;

export function BugReportModal({
	sessionId,
	turns,
	request,
	onClose,
}: {
	sessionId: string;
	turns: BugReportTurn[];
	request: (body: Record<string, unknown>) => Promise<{ report: string; filename: string }>;
	onClose: () => void;
}) {
	const chatTurns = turns.filter((turn) => turn.role === 'user' || turn.role === 'assistant').slice(-MAX_TURNS);
	const [step, setStep] = useState<'choose' | 'review'>('choose');
	const [chosen, setChosen] = useState<string[]>(() => chatTurns.slice(-DEFAULT_TURNS).map((turn) => turn.id));
	const [includeErrors, setIncludeErrors] = useState(true);
	const [report, setReport] = useState('');
	const [filename, setFilename] = useState('gobuildwp-bug-report.md');
	const [loading, setLoading] = useState(false);
	const [error, setError] = useState('');
	const [copied, setCopied] = useState('');

	useEffect(() => {
		if (!copied) {
			return undefined;
		}
		const timer = window.setTimeout(() => setCopied(''), 4000);
		return () => window.clearTimeout(timer);
	}, [copied]);

	const build = async () => {
		setLoading(true);
		setError('');
		try {
			const body = await request({
				session_id: sessionId,
				message_ids: chosen,
				include_ability_errors: includeErrors,
			});
			setReport(body.report);
			setFilename(body.filename || filename);
			setStep('review');
		} catch (err) {
			setError(err instanceof Error ? err.message : String(err));
		} finally {
			setLoading(false);
		}
	};

	const copy = async () => {
		try {
			await navigator.clipboard.writeText(report);
			setCopied('Copied to the clipboard.');
		} catch {
			// Clipboard access can be refused (no HTTPS, no permission): select it instead.
			const field = document.getElementById('wppilot-chat-bug-report-text') as HTMLTextAreaElement | null;
			field?.focus();
			field?.select();
			setCopied('Copying was blocked by the browser. The report is selected: press Ctrl+C (or Cmd+C).');
		}
	};

	const download = () => {
		const blob = new Blob([report], { type: 'text/markdown;charset=utf-8' });
		const url = URL.createObjectURL(blob);
		const link = document.createElement('a');
		link.href = url;
		link.download = filename;
		document.body.appendChild(link);
		link.click();
		link.remove();
		window.setTimeout(() => URL.revokeObjectURL(url), 1000);
	};

	return (
		<Modal title="Report a bug" onRequestClose={onClose} className="wppilot-chat__bug-modal" size="large">
			{error && <Notice status="error" onRemove={() => setError('')}>{error}</Notice>}
			{step === 'choose' ? (
				<div className="wppilot-chat__bug-choose">
					<p>
						This builds a report with your WordPress, PHP and plugin versions, the chat turns you tick and recent ability errors.
						Nothing is sent: you review it next, then copy or download it and share it yourself.
					</p>
					<fieldset className="wppilot-chat__bug-turns">
						<legend>Chat turns to include</legend>
						{chatTurns.length === 0 && <p className="wppilot-chat__bug-empty">This chat has no turns yet.</p>}
						{chatTurns.length > 0 && (
							<div className="wppilot-chat__bug-turn-actions">
								<Button variant="link" onClick={() => setChosen(chatTurns.map((turn) => turn.id))}>Select all</Button>
								<Button variant="link" onClick={() => setChosen([])}>Select none</Button>
							</div>
						)}
						{chatTurns.map((turn) => {
							const preview = turn.content.replace(/\s+/g, ' ').trim();
							return (
								<CheckboxControl
									key={turn.id}
									label={`${turn.role === 'user' ? 'You' : 'Assistant'}: ${preview === '' ? '(no text)' : preview.slice(0, 90)}${preview.length > 90 ? '…' : ''}`}
									checked={chosen.includes(turn.id)}
									onChange={(checked) => setChosen((current) => (
										checked ? [...current, turn.id] : current.filter((id) => id !== turn.id)
									))}
								/>
							);
						})}
					</fieldset>
					<CheckboxControl
						label="Include recent ability and MCP request errors"
						checked={includeErrors}
						onChange={setIncludeErrors}
					/>
					<div className="wppilot-chat__confirm-actions">
						<Button variant="tertiary" onClick={onClose}>Cancel</Button>
						<Button variant="primary" onClick={() => void build()} disabled={loading} isBusy={loading}>
							{loading ? 'Building…' : 'Build report'}
						</Button>
					</div>
				</div>
			) : (
				<div className="wppilot-chat__bug-review">
					<p id="wppilot-chat-bug-report-help">
						Secrets, tokens, passwords, emails and server paths were redacted. Read it through and edit anything else you would rather not share.
					</p>
					<label className="screen-reader-text" htmlFor="wppilot-chat-bug-report-text">Bug report</label>
					<textarea
						id="wppilot-chat-bug-report-text"
						className="wppilot-chat__bug-text"
						value={report}
						onChange={(event) => setReport(event.target.value)}
						aria-describedby="wppilot-chat-bug-report-help"
						spellCheck={false}
						rows={18}
					/>
					<p className="wppilot-chat__bug-status" role="status">{copied}</p>
					<div className="wppilot-chat__confirm-actions">
						<Button variant="tertiary" onClick={() => setStep('choose')}>Back</Button>
						<Button variant="secondary" onClick={download}>Download .md</Button>
						<Button variant="primary" onClick={() => void copy()}>Copy report</Button>
					</div>
				</div>
			)}
			{loading && step === 'review' && <Spinner />}
		</Modal>
	);
}

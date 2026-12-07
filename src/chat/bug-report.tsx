/**
 * "Report a bug": build a redacted Markdown report the person reviews, edits
 * and then copies or downloads. Nothing is sent anywhere by this component or
 * by the route it calls; sharing the report is the person's own step.
 */
import { useEffect, useState } from '@wordpress/element';
import { Button, CheckboxControl, Modal, Notice, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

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
			setCopied(__('Copied to the clipboard.', 'wppilot'));
		} catch {
			// Clipboard access can be refused (no HTTPS, no permission): select it instead.
			const field = document.getElementById('wppilot-chat-bug-report-text') as HTMLTextAreaElement | null;
			field?.focus();
			field?.select();
			setCopied(__('Copying was blocked by the browser. The report is selected: press Ctrl+C (or Cmd+C).', 'wppilot'));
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
		<Modal title={__('Report a bug', 'wppilot')} onRequestClose={onClose} className="wppilot-chat__bug-modal" size="large">
			{error && <Notice status="error" onRemove={() => setError('')}>{error}</Notice>}
			{step === 'choose' ? (
				<div className="wppilot-chat__bug-choose">
					<p>
						{__('This builds a report with your WordPress, PHP and plugin versions, the chat turns you tick and recent ability errors. Nothing is sent: you review it next, then copy or download it and share it yourself.', 'wppilot')}
					</p>
					<fieldset className="wppilot-chat__bug-turns">
						<legend>{__('Chat turns to include', 'wppilot')}</legend>
						{chatTurns.length === 0 && <p className="wppilot-chat__bug-empty">{__('This chat has no turns yet.', 'wppilot')}</p>}
						{chatTurns.length > 0 && (
							<div className="wppilot-chat__bug-turn-actions">
								<Button variant="link" onClick={() => setChosen(chatTurns.map((turn) => turn.id))}>{__('Select all', 'wppilot')}</Button>
								<Button variant="link" onClick={() => setChosen([])}>{__('Select none', 'wppilot')}</Button>
							</div>
						)}
						{chatTurns.map((turn) => {
							const preview = turn.content.replace(/\s+/g, ' ').trim();
							const excerpt = preview === ''
								? __('(no text)', 'wppilot')
								: `${preview.slice(0, 90)}${preview.length > 90 ? '…' : ''}`;
							return (
								<CheckboxControl
									key={turn.id}
									label={turn.role === 'user'
										? sprintf(/* translators: %s: the start of a chat message the person wrote. */ __('You: %s', 'wppilot'), excerpt)
										: sprintf(/* translators: %s: the start of a chat message from the AI assistant. */ __('Assistant: %s', 'wppilot'), excerpt)}
									checked={chosen.includes(turn.id)}
									onChange={(checked) => setChosen((current) => (
										checked ? [...current, turn.id] : current.filter((id) => id !== turn.id)
									))}
								/>
							);
						})}
					</fieldset>
					<CheckboxControl
						label={__('Include recent ability and MCP request errors', 'wppilot')}
						checked={includeErrors}
						onChange={setIncludeErrors}
					/>
					<div className="wppilot-chat__confirm-actions">
						<Button variant="tertiary" onClick={onClose}>{__('Cancel', 'wppilot')}</Button>
						<Button variant="primary" onClick={() => void build()} disabled={loading} isBusy={loading}>
							{loading ? __('Building…', 'wppilot') : __('Build report', 'wppilot')}
						</Button>
					</div>
				</div>
			) : (
				<div className="wppilot-chat__bug-review">
					<p id="wppilot-chat-bug-report-help">
						{__('Secrets, tokens, passwords, emails and server paths were redacted. Read it through and edit anything else you would rather not share.', 'wppilot')}
					</p>
					<label className="screen-reader-text" htmlFor="wppilot-chat-bug-report-text">{__('Bug report', 'wppilot')}</label>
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
						<Button variant="tertiary" onClick={() => setStep('choose')}>{__('Back', 'wppilot')}</Button>
						<Button variant="secondary" onClick={download}>{__('Download .md', 'wppilot')}</Button>
						<Button variant="primary" onClick={() => void copy()}>{__('Copy report', 'wppilot')}</Button>
					</div>
				</div>
			)}
			{loading && step === 'review' && <Spinner />}
		</Modal>
	);
}

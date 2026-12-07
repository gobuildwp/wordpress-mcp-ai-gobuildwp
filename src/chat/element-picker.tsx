/**
 * Element picker: point at something on this site so the next chat message
 * knows exactly which element it is about.
 *
 * The picker opens one of this site's pages (the front end or the block
 * editor) in a same-origin frame, lets the person click it, drag a box around
 * it or walk the DOM with the keyboard, and reads a reference off the DOM. It
 * never changes the page: clicks are swallowed while picking, and the only
 * things it adds to the frame are its own highlight boxes, removed on close.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { Button, CheckboxControl, Modal, Notice } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';

export type ElementRef = {
	context: 'frontend' | 'block-editor' | 'admin';
	url: string;
	selector: string;
	selector_unique: boolean;
	tag: string;
	element_id: string;
	classes: string[];
	text: string;
	html: string;
	box: { x: number; y: number; width: number; height: number } | Record<string, never>;
	viewport: { width: number; height: number } | Record<string, never>;
	post_id: number;
	block?: { client_id: string; name: string };
	builder?: {
		name: 'elementor';
		element_id: string;
		element_type: string;
		widget_type: string;
		document_id: number;
	};
};

export type PickedImage = {
	id: string;
	name: string;
	mime_type: string;
	data: string;
	size: number;
};

export const MAX_ELEMENT_REFS = 3;

const HTML_LIMIT = 1500;
const TEXT_LIMIT = 300;
const SELECTOR_LIMIT = 480;
const DRAG_THRESHOLD = 6;
const CAPTURE_MAX_SIDE = 1200;
const CAPTURE_MAX_NODES = 600;
const CAPTURE_MAX_BYTES = 3 * 1024 * 1024;
const OVERLAY_ID = 'wppilot-element-picker-overlay';

/** A short human label for a reference: what a chip shows. */
export function elementRefLabel(ref: ElementRef): string {
	if (ref.block?.name) {
		return ref.block.name.replace(/^core\//, '');
	}
	if (ref.builder?.widget_type) {
		return sprintf(/* translators: %s: an Elementor widget or element type, such as "heading". */ __('Elementor %s', 'wppilot'), ref.builder.widget_type.replace(/\.default$/, ''));
	}
	if (ref.builder) {
		return sprintf(/* translators: %s: an Elementor widget or element type, such as "heading". */ __('Elementor %s', 'wppilot'), ref.builder.element_type || __('element', 'wppilot'));
	}
	const id = ref.element_id ? `#${ref.element_id}` : '';
	const cls = !id && ref.classes.length > 0 ? `.${ref.classes[0]}` : '';
	return `${ref.tag}${id}${cls}`;
}

export function elementRefDescription(ref: ElementRef): string {
	if (!ref.text) {
		return elementRefLabel(ref);
	}
	return sprintf(/* translators: 1: a short element label, such as "paragraph" or "div.hero". 2: the start of the element's text. */ __('%1$s “%2$s”', 'wppilot'), elementRefLabel(ref), `${ref.text.slice(0, 60)}${ref.text.length > 60 ? '…' : ''}`);
}

function clip(value: string, limit: number): string {
	return value.length > limit ? `${value.slice(0, limit - 1)}…` : value;
}

function cssEscape(win: Window, value: string): string {
	const escape = (win as Window & { CSS?: { escape?: (v: string) => string } }).CSS?.escape;
	return escape ? escape(value) : value.replace(/[^a-zA-Z0-9_-]/g, (char) => `\\${char}`);
}

function isElement(node: unknown): node is HTMLElement {
	return !!node && typeof node === 'object' && (node as Node).nodeType === 1;
}

function buildSelector(element: HTMLElement): { selector: string; unique: boolean } {
	const doc = element.ownerDocument;
	const win = doc.defaultView || window;
	const parts: string[] = [];
	let node: HTMLElement | null = element;
	while (node && node !== doc.documentElement) {
		if (node.id) {
			const idSelector = `#${cssEscape(win, node.id)}`;
			let count = 0;
			try {
				count = doc.querySelectorAll(idSelector).length;
			} catch {
				count = 0;
			}
			if (count === 1) {
				parts.unshift(idSelector);
				break;
			}
		}
		if (node === doc.body) {
			parts.unshift('body');
			break;
		}
		const parent: HTMLElement | null = node.parentElement;
		let part = node.tagName.toLowerCase();
		if (parent) {
			const tagName = node.tagName;
			const siblings = Array.from(parent.children).filter((child) => child.tagName === tagName);
			if (siblings.length > 1) {
				part += `:nth-of-type(${siblings.indexOf(node) + 1})`;
			}
		}
		parts.unshift(part);
		node = parent;
	}
	while (parts.join(' > ').length > SELECTOR_LIMIT && parts.length > 1) {
		parts.shift();
	}
	const selector = parts.join(' > ');
	let unique = false;
	try {
		unique = doc.querySelectorAll(selector).length === 1 && doc.querySelector(selector) === element;
	} catch {
		unique = false;
	}
	return { selector, unique };
}

/** Markup with scripts, styles and anything secret-looking taken out. */
function trimmedMarkup(element: HTMLElement): string {
	const clone = element.cloneNode(true) as HTMLElement;
	clone.querySelectorAll('script, style, noscript, template').forEach((node) => node.remove());
	const all = [clone, ...Array.from(clone.querySelectorAll<HTMLElement>('*'))];
	for (const node of all) {
		node.removeAttribute('nonce');
		node.removeAttribute('data-nonce');
		if (node.id === OVERLAY_ID) {
			node.remove();
			continue;
		}
		if (node.tagName === 'INPUT') {
			const input = node as HTMLInputElement;
			const type = (input.getAttribute('type') || '').toLowerCase();
			if (type === 'password' || type === 'hidden' || /nonce|token|key|secret/i.test(input.name)) {
				input.removeAttribute('value');
			}
		}
	}
	return clip(clone.outerHTML.replace(/\s+/g, ' ').trim(), HTML_LIMIT);
}

function postIdFor(frameWindow: Window, doc: Document): number {
	try {
		const fromUrl = Number(new URL(frameWindow.location.href).searchParams.get('post') || 0);
		if (fromUrl > 0) {
			return fromUrl;
		}
		const wp = (frameWindow as Window & { wp?: { data?: { select?: (store: string) => { getCurrentPostId?: () => unknown } } } }).wp;
		const fromStore = wp?.data?.select?.('core/editor')?.getCurrentPostId?.();
		if (typeof fromStore === 'number' && fromStore > 0) {
			return fromStore;
		}
	} catch {
		// Fall through to the body classes.
	}
	const match = doc.body?.className.match(/\b(?:postid|page-id)-(\d+)\b/);
	return match ? Number(match[1]) : 0;
}

function readElementRef(
	element: HTMLElement,
	context: ElementRef['context'],
	frameWindow: Window,
): ElementRef {
	const doc = element.ownerDocument;
	const view = doc.defaultView || frameWindow;
	const rect = element.getBoundingClientRect();
	const { selector, unique } = buildSelector(element);
	const ref: ElementRef = {
		context,
		url: frameWindow.location.href,
		selector,
		selector_unique: unique,
		tag: element.tagName.toLowerCase(),
		element_id: element.id || '',
		classes: Array.from(element.classList).slice(0, 8),
		text: clip((element.textContent || '').replace(/\s+/g, ' ').trim(), TEXT_LIMIT),
		html: trimmedMarkup(element),
		box: {
			x: Math.round(rect.left + view.scrollX),
			y: Math.round(rect.top + view.scrollY),
			width: Math.round(rect.width),
			height: Math.round(rect.height),
		},
		viewport: { width: view.innerWidth, height: view.innerHeight },
		post_id: postIdFor(frameWindow, doc),
	};

	const block = element.closest<HTMLElement>('[data-block]');
	if (block) {
		ref.block = {
			client_id: block.getAttribute('data-block') || '',
			name: block.getAttribute('data-type') || '',
		};
	}
	const elementor = element.closest<HTMLElement>('[data-element_type][data-id]');
	if (elementor) {
		const documentWrapper = elementor.closest<HTMLElement>('[data-elementor-id]');
		ref.builder = {
			name: 'elementor',
			element_id: elementor.getAttribute('data-id') || '',
			element_type: elementor.getAttribute('data-element_type') || '',
			widget_type: elementor.getAttribute('data-widget_type') || '',
			document_id: Number(documentWrapper?.getAttribute('data-elementor-id') || 0),
		};
	}
	return ref;
}

/** Where picking happens: the block editor's canvas frame when there is one. */
function resolveTarget(frame: HTMLIFrameElement): { doc: Document; context: ElementRef['context'] } | null {
	const outer = frame.contentDocument;
	if (!outer || !outer.body) {
		return null;
	}
	const canvas = outer.querySelector<HTMLIFrameElement>('iframe[name="editor-canvas"]');
	if (canvas?.contentDocument?.body) {
		return { doc: canvas.contentDocument, context: 'block-editor' };
	}
	if (outer.querySelector('.block-editor-block-list__layout')) {
		return { doc: outer, context: 'block-editor' };
	}
	const isAdmin = /\/wp-admin\//.test(frame.contentWindow?.location.pathname || '');
	return { doc: outer, context: isAdmin ? 'admin' : 'frontend' };
}

function isPickable(node: unknown, doc: Document): node is HTMLElement {
	if (!isElement(node) || node === doc.documentElement || node === doc.body) {
		return false;
	}
	if (node.id === OVERLAY_ID || node.closest(`#${OVERLAY_ID}, #wpadminbar`)) {
		return false;
	}
	return true;
}

function firstPickable(doc: Document): HTMLElement | null {
	const candidates = [
		doc.querySelector('.is-root-container'),
		doc.querySelector('main'),
		...Array.from(doc.body?.children || []),
	];
	for (const candidate of candidates) {
		if (isPickable(candidate, doc)) {
			return candidate;
		}
	}
	return null;
}

function ensureOverlay(doc: Document): { box: HTMLElement; drag: HTMLElement } {
	let root = doc.getElementById(OVERLAY_ID);
	if (!root) {
		root = doc.createElement('div');
		root.id = OVERLAY_ID;
		root.setAttribute('aria-hidden', 'true');
		root.style.cssText = 'position:fixed;inset:0;pointer-events:none;z-index:2147483647;';
		const box = doc.createElement('div');
		box.dataset.part = 'box';
		box.style.cssText = 'position:fixed;display:none;box-sizing:border-box;border:2px solid #3858e9;background:rgba(56,88,233,.12);border-radius:2px;';
		const drag = doc.createElement('div');
		drag.dataset.part = 'drag';
		drag.style.cssText = 'position:fixed;display:none;box-sizing:border-box;border:1px dashed #1d2327;background:rgba(29,35,39,.08);';
		root.append(box, drag);
		doc.body.appendChild(root);
	}
	return {
		box: root.querySelector<HTMLElement>('[data-part="box"]') as HTMLElement,
		drag: root.querySelector<HTMLElement>('[data-part="drag"]') as HTMLElement,
	};
}

function placeBox(box: HTMLElement, rect: { left: number; top: number; width: number; height: number } | null) {
	if (!rect) {
		box.style.display = 'none';
		return;
	}
	box.style.display = 'block';
	box.style.left = `${rect.left}px`;
	box.style.top = `${rect.top}px`;
	box.style.width = `${Math.max(rect.width, 2)}px`;
	box.style.height = `${Math.max(rect.height, 2)}px`;
}

/** The smallest element whose box contains the dragged rectangle. */
function elementForRect(doc: Document, left: number, top: number, right: number, bottom: number): HTMLElement | null {
	let node: Element | null = doc.elementFromPoint((left + right) / 2, (top + bottom) / 2);
	while (node && node !== doc.body) {
		const rect = node.getBoundingClientRect();
		if (rect.left <= left + 2 && rect.top <= top + 2 && rect.right >= right - 2 && rect.bottom >= bottom - 2) {
			break;
		}
		node = node.parentElement;
	}
	return isPickable(node, doc) ? node : null;
}

function base64Size(dataUrl: string): number {
	const base64 = dataUrl.slice(dataUrl.indexOf(',') + 1);
	const padding = base64.endsWith('==') ? 2 : base64.endsWith('=') ? 1 : 0;
	return Math.floor((base64.length * 3) / 4) - padding;
}

async function inlineImages(clone: HTMLElement, baseUrl: string): Promise<number> {
	let skipped = 0;
	await Promise.all(Array.from(clone.querySelectorAll('img')).map(async (img) => {
		img.removeAttribute('srcset');
		const src = img.getAttribute('src') || '';
		if (!src || src.startsWith('data:')) {
			return;
		}
		const absolute = new URL(src, baseUrl);
		if (absolute.origin !== window.location.origin) {
			img.removeAttribute('src');
			skipped++;
			return;
		}
		try {
			const blob = await (await fetch(absolute.href, { credentials: 'same-origin' })).blob();
			const dataUrl = await new Promise<string>((resolve, reject) => {
				const reader = new FileReader();
				reader.onloadend = () => (typeof reader.result === 'string' ? resolve(reader.result) : reject(new Error('read')));
				reader.onerror = () => reject(new Error('read'));
				reader.readAsDataURL(blob);
			});
			img.setAttribute('src', dataUrl);
		} catch {
			img.removeAttribute('src');
			skipped++;
		}
	}));
	return skipped;
}

/**
 * Rasterise one element: clone it with its computed styles inlined, draw the
 * clone through an SVG foreignObject onto a canvas. Same technique as the
 * visual runtime, scoped to the element. Cross-origin images are left out.
 */
export async function captureElement(element: HTMLElement): Promise<{ image: PickedImage; note: string }> {
	const doc = element.ownerDocument;
	const view = doc.defaultView;
	if (!view) {
		throw new Error(__('The preview is no longer available.', 'wppilot'));
	}
	const rect = element.getBoundingClientRect();
	const width = Math.ceil(rect.width);
	const height = Math.ceil(rect.height);
	if (width < 1 || height < 1) {
		throw new Error(__('This element has no visible size to capture.', 'wppilot'));
	}
	const sources = [element, ...Array.from(element.querySelectorAll<HTMLElement>('*'))];
	if (sources.length > CAPTURE_MAX_NODES) {
		throw new Error(__('This element is too large to capture. Pick a smaller part of it.', 'wppilot'));
	}

	const clone = element.cloneNode(true) as HTMLElement;
	const clones = [clone, ...Array.from(clone.querySelectorAll<HTMLElement>('*'))];
	// Styles first, while source and clone still line up node for node.
	sources.forEach((source, index) => {
		const target = clones[index];
		if (!target || typeof target.setAttribute !== 'function') {
			return;
		}
		const computed = view.getComputedStyle(source);
		let text = '';
		for (let i = 0; i < computed.length; i++) {
			const property = computed[i];
			text += `${property}:${computed.getPropertyValue(property)};`;
		}
		target.setAttribute('style', text);
	});
	clone.style.margin = '0';
	clone.style.position = 'static';
	clone.style.transform = 'none';
	clone.querySelectorAll('script, noscript, iframe, video, audio, object, embed').forEach((node) => node.remove());
	const skipped = await inlineImages(clone, view.location.href);

	const scale = Math.min(1, CAPTURE_MAX_SIDE / Math.max(width, height));
	const serialised = new XMLSerializer().serializeToString(clone);
	const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}"><foreignObject width="100%" height="100%"><div xmlns="http://www.w3.org/1999/xhtml">${serialised}</div></foreignObject></svg>`;

	const data = await new Promise<string>((resolve, reject) => {
		const image = new Image();
		image.onload = () => {
			const canvas = document.createElement('canvas');
			canvas.width = Math.max(1, Math.round(width * scale));
			canvas.height = Math.max(1, Math.round(height * scale));
			const context = canvas.getContext('2d');
			if (!context) {
				reject(new Error(__('This browser cannot draw the capture.', 'wppilot')));
				return;
			}
			context.fillStyle = '#ffffff';
			context.fillRect(0, 0, canvas.width, canvas.height);
			context.scale(scale, scale);
			context.drawImage(image, 0, 0);
			try {
				let url = canvas.toDataURL('image/png');
				if (base64Size(url) > CAPTURE_MAX_BYTES) {
					url = canvas.toDataURL('image/jpeg', 0.85);
				}
				resolve(url);
			} catch {
				reject(new Error(__('The browser blocked reading the capture back.', 'wppilot')));
			}
		};
		image.onerror = () => reject(new Error(__('This element uses markup the capture cannot draw.', 'wppilot')));
		image.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
	});

	const size = base64Size(data);
	if (size > CAPTURE_MAX_BYTES) {
		throw new Error(__('The capture is larger than 3 MB. Pick a smaller element.', 'wppilot'));
	}
	const mime = data.startsWith('data:image/jpeg') ? 'image/jpeg' : 'image/png';
	return {
		image: {
			id: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
			name: `element-${element.tagName.toLowerCase()}.${mime === 'image/jpeg' ? 'jpg' : 'png'}`,
			mime_type: mime,
			data,
			size,
		},
		note: skipped > 0
			? sprintf(
				/* translators: %d: number of images left out of an element screenshot. */
				_n('%d image from another site was left out of the capture.', '%d images from other sites were left out of the capture.', skipped, 'wppilot'),
				skipped,
			)
			: '',
	};
}

function sameOrigin(url: string): string | null {
	try {
		const parsed = new URL(url, window.location.href);
		if (parsed.origin !== window.location.origin || !/^https?:$/.test(parsed.protocol)) {
			return null;
		}
		return parsed.href;
	} catch {
		return null;
	}
}

export function ElementPickerModal({
	startUrl,
	canCaptureImage,
	onPick,
	onClose,
}: {
	startUrl: string;
	canCaptureImage: boolean;
	onPick: (ref: ElementRef, image: PickedImage | null, note: string) => void;
	onClose: () => void;
}) {
	const frameRef = useRef<HTMLIFrameElement>(null);
	const [address, setAddress] = useState(startUrl);
	const [frameUrl, setFrameUrl] = useState(startUrl);
	const [picking, setPicking] = useState(true);
	const [frameError, setFrameError] = useState('');
	const [current, setCurrent] = useState<HTMLElement | null>(null);
	const [selected, setSelected] = useState<ElementRef | null>(null);
	const [selectedElement, setSelectedElement] = useState<HTMLElement | null>(null);
	const [includeImage, setIncludeImage] = useState(false);
	const [capturing, setCapturing] = useState(false);
	const [captureError, setCaptureError] = useState('');
	const [targetVersion, setTargetVersion] = useState(0);
	const targetRef = useRef<{ doc: Document; context: ElementRef['context'] } | null>(null);
	const currentRef = useRef<HTMLElement | null>(null);

	const moveTo = useCallback((element: HTMLElement | null) => {
		currentRef.current = element;
		setCurrent(element);
		const target = targetRef.current;
		if (!target) {
			return;
		}
		const { box } = ensureOverlay(target.doc);
		placeBox(box, element ? element.getBoundingClientRect() : null);
		if (element) {
			const rect = element.getBoundingClientRect();
			const view = target.doc.defaultView;
			if (view && (rect.bottom < 0 || rect.top > view.innerHeight)) {
				element.scrollIntoView({ block: 'center' });
				placeBox(box, element.getBoundingClientRect());
			}
		}
	}, []);

	const select = useCallback((element: HTMLElement | null) => {
		const target = targetRef.current;
		const frameWindow = frameRef.current?.contentWindow;
		if (!element || !target || !frameWindow) {
			return;
		}
		moveTo(element);
		setSelected(readElementRef(element, target.context, frameWindow));
		setSelectedElement(element);
		setCaptureError('');
		setPicking(false);
	}, [moveTo]);

	const walk = useCallback((direction: 'parent' | 'child' | 'previous' | 'next') => {
		const target = targetRef.current;
		const from = currentRef.current;
		if (!target) {
			return;
		}
		if (!from) {
			moveTo(firstPickable(target.doc));
			return;
		}
		let next: Element | null = null;
		if (direction === 'parent') {
			next = from.parentElement;
		} else if (direction === 'child') {
			next = Array.from(from.children).find((child) => isPickable(child, target.doc)) || null;
		} else if (direction === 'previous') {
			next = from.previousElementSibling;
			while (next && !isPickable(next, target.doc)) {
				next = next.previousElementSibling;
			}
		} else {
			next = from.nextElementSibling;
			while (next && !isPickable(next, target.doc)) {
				next = next.nextElementSibling;
			}
		}
		if (isPickable(next, target.doc)) {
			moveTo(next);
		}
	}, [moveTo]);

	// Find the document to pick in; the block editor mounts its canvas frame late.
	useEffect(() => {
		const timer = window.setInterval(() => {
			const frame = frameRef.current;
			if (!frame) {
				return;
			}
			let next: ReturnType<typeof resolveTarget> = null;
			try {
				next = resolveTarget(frame);
			} catch {
				next = null;
			}
			if (next && next.doc !== targetRef.current?.doc) {
				targetRef.current = next;
				setTargetVersion((value) => value + 1);
			}
		}, 500);
		return () => window.clearInterval(timer);
	}, []);

	// Pointer and keyboard handling inside the frame while picking.
	useEffect(() => {
		const target = targetRef.current;
		const frameDoc = frameRef.current?.contentDocument || null;
		if (!target) {
			return undefined;
		}
		const { doc } = target;
		const { box, drag } = ensureOverlay(doc);
		if (!picking) {
			placeBox(drag, null);
			return () => undefined;
		}

		let start: { x: number; y: number } | null = null;
		let dragged = false;

		const onMove = (event: MouseEvent) => {
			if (start) {
				const left = Math.min(start.x, event.clientX);
				const top = Math.min(start.y, event.clientY);
				const width = Math.abs(event.clientX - start.x);
				const height = Math.abs(event.clientY - start.y);
				if (width > DRAG_THRESHOLD || height > DRAG_THRESHOLD) {
					dragged = true;
					placeBox(drag, { left, top, width, height });
				}
				return;
			}
			if (isPickable(event.target, doc)) {
				moveTo(event.target);
			}
		};
		const onDown = (event: MouseEvent) => {
			if (event.button !== 0) {
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			start = { x: event.clientX, y: event.clientY };
			dragged = false;
		};
		const onUp = (event: MouseEvent) => {
			if (!start) {
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			const origin = start;
			start = null;
			placeBox(drag, null);
			if (dragged) {
				select(elementForRect(
					doc,
					Math.min(origin.x, event.clientX),
					Math.min(origin.y, event.clientY),
					Math.max(origin.x, event.clientX),
					Math.max(origin.y, event.clientY),
				));
			} else if (isPickable(event.target, doc)) {
				select(event.target);
			}
		};
		// Nothing on the page reacts while picking: no links, no buttons, no editor selection.
		const swallow = (event: Event) => {
			event.preventDefault();
			event.stopPropagation();
		};
		const onKey = (event: KeyboardEvent) => {
			const map: Record<string, 'parent' | 'child' | 'previous' | 'next'> = {
				ArrowUp: 'parent',
				ArrowDown: 'child',
				ArrowLeft: 'previous',
				ArrowRight: 'next',
			};
			if (map[event.key]) {
				swallow(event);
				walk(map[event.key]);
			} else if (event.key === 'Enter' || event.key === ' ') {
				swallow(event);
				select(currentRef.current);
			} else if (event.key === 'Escape') {
				swallow(event);
				onClose();
			}
		};
		const onScroll = () => {
			placeBox(box, currentRef.current ? currentRef.current.getBoundingClientRect() : null);
		};

		const docs = frameDoc && frameDoc !== doc ? [doc, frameDoc] : [doc];
		doc.addEventListener('mousemove', onMove, true);
		doc.addEventListener('mousedown', onDown, true);
		doc.addEventListener('mouseup', onUp, true);
		doc.addEventListener('click', swallow, true);
		doc.addEventListener('dblclick', swallow, true);
		doc.addEventListener('submit', swallow, true);
		doc.addEventListener('scroll', onScroll, true);
		docs.forEach((item) => item.addEventListener('keydown', onKey, true));
		return () => {
			doc.removeEventListener('mousemove', onMove, true);
			doc.removeEventListener('mousedown', onDown, true);
			doc.removeEventListener('mouseup', onUp, true);
			doc.removeEventListener('click', swallow, true);
			doc.removeEventListener('dblclick', swallow, true);
			doc.removeEventListener('submit', swallow, true);
			doc.removeEventListener('scroll', onScroll, true);
			docs.forEach((item) => item.removeEventListener('keydown', onKey, true));
		};
	}, [moveTo, onClose, picking, select, targetVersion, walk]);

	// Leave the page as it was found.
	useEffect(() => () => {
		try {
			targetRef.current?.doc.getElementById(OVERLAY_ID)?.remove();
		} catch {
			// The frame is already gone.
		}
	}, []);

	const onFrameLoad = () => {
		const frame = frameRef.current;
		try {
			const href = frame?.contentWindow?.location.href || '';
			if (!sameOrigin(href)) {
				throw new Error('cross-origin');
			}
			setAddress(href);
			setFrameError('');
		} catch {
			setFrameError(__('That page cannot be read from here. Only pages on this site can be picked from.', 'wppilot'));
			targetRef.current = null;
			return;
		}
		currentRef.current = null;
		setCurrent(null);
		setSelected(null);
	};

	const go = () => {
		const url = sameOrigin(address.trim());
		if (!url) {
			setFrameError(__('Enter an address on this site.', 'wppilot'));
			return;
		}
		setFrameError('');
		targetRef.current = null;
		setFrameUrl(url);
		setPicking(true);
	};

	const confirm = async () => {
		if (!selected) {
			return;
		}
		if (!includeImage || !selectedElement) {
			onPick(selected, null, '');
			return;
		}
		setCapturing(true);
		setCaptureError('');
		try {
			const { image, note } = await captureElement(selectedElement);
			onPick(selected, image, note);
		} catch (err) {
			setCaptureError(sprintf(
				/* translators: %s: why the screenshot of the element failed. */
				__('%s You can add the element without a screenshot.', 'wppilot'),
				err instanceof Error ? err.message : String(err),
			));
		} finally {
			setCapturing(false);
		}
	};

	const currentLabel = current
		? `${current.tagName.toLowerCase()}${current.id ? `#${current.id}` : ''}${current.classList.length > 0 && !current.id ? `.${current.classList[0]}` : ''}`
		: '';

	return (
		<Modal
			title={__('Pick an element', 'wppilot')}
			onRequestClose={onClose}
			className="wppilot-chat__picker-modal"
			size="fill"
		>
			<div className="wppilot-chat__picker">
				<form
					className="wppilot-chat__picker-bar"
					onSubmit={(event) => {
						event.preventDefault();
						go();
					}}
				>
					<label className="screen-reader-text" htmlFor="wppilot-chat-picker-url">{__('Page address', 'wppilot')}</label>
					<input
						id="wppilot-chat-picker-url"
						type="url"
						value={address}
						onChange={(event) => setAddress(event.target.value)}
					/>
					<Button variant="secondary" type="submit">{__('Open', 'wppilot')}</Button>
					<Button
						variant={picking ? 'primary' : 'secondary'}
						aria-pressed={picking}
						onClick={() => {
							setPicking((value) => !value);
							setSelected(null);
						}}
					>
						{picking ? __('Picking: on', 'wppilot') : __('Picking: off', 'wppilot')}
					</Button>
				</form>
				<p className="wppilot-chat__picker-help" id="wppilot-chat-picker-help">
					{picking
						? __('Click an element or drag a box around it. With the keyboard: arrow keys move between elements (Up for the parent, Down for a child, Left and Right for siblings), Enter picks, Esc closes.', 'wppilot')
						: __('Picking is off: use the page normally to get where you want, then turn picking back on.', 'wppilot')}
				</p>
				{frameError && <Notice status="warning" isDismissible={false}>{frameError}</Notice>}
				<div className="wppilot-chat__picker-body">
					<iframe
						ref={frameRef}
						className="wppilot-chat__picker-frame"
						src={frameUrl}
						title={__('Page preview for picking an element', 'wppilot')}
						aria-describedby="wppilot-chat-picker-help"
						onLoad={onFrameLoad}
					/>
					<div className="wppilot-chat__picker-side">
						<div className="wppilot-chat__picker-walk" role="group" aria-label={__('Move between elements', 'wppilot')}>
							<Button variant="secondary" size="compact" onClick={() => walk('parent')} disabled={!picking}>{__('Parent', 'wppilot')}</Button>
							<Button variant="secondary" size="compact" onClick={() => walk('child')} disabled={!picking}>{__('Child', 'wppilot')}</Button>
							<Button variant="secondary" size="compact" onClick={() => walk('previous')} disabled={!picking}>{__('Previous', 'wppilot')}</Button>
							<Button variant="secondary" size="compact" onClick={() => walk('next')} disabled={!picking}>{__('Next', 'wppilot')}</Button>
							<Button variant="secondary" size="compact" onClick={() => select(currentRef.current)} disabled={!picking || !current}>{__('Pick this', 'wppilot')}</Button>
						</div>
						<p className="wppilot-chat__picker-current" aria-live="polite">
							{selected
								? sprintf(/* translators: %s: a short description of the picked element. */ __('Picked: %s', 'wppilot'), elementRefDescription(selected))
								: current
									? sprintf(/* translators: %s: a short label for the highlighted element, such as "div.hero". */ __('Highlighted: %s', 'wppilot'), currentLabel)
									: __('Nothing highlighted yet.', 'wppilot')}
						</p>
						{selected && (
							<dl className="wppilot-chat__picker-details">
								<dt>{__('Selector', 'wppilot')}</dt>
								<dd><code>{selected.selector}</code>{selected.selector_unique ? '' : <> {__('(not unique)', 'wppilot')}</>}</dd>
								{selected.block && (
									<>
										<dt>{__('Block', 'wppilot')}</dt>
										<dd><code>{selected.block.name}</code> {selected.block.client_id}</dd>
									</>
								)}
								{selected.builder && (
									<>
										<dt>Elementor</dt>
										<dd><code>{selected.builder.widget_type || selected.builder.element_type}</code> {selected.builder.element_id}</dd>
									</>
								)}
								{'width' in selected.box && (
									<>
										<dt>{__('Box', 'wppilot')}</dt>
										<dd>{sprintf(
											/* translators: 1: width in pixels, 2: height in pixels, 3: left position, 4: top position. */
											__('%1$d × %2$d at %3$d, %4$d', 'wppilot'),
											selected.box.width,
											selected.box.height,
											selected.box.x,
											selected.box.y,
										)}</dd>
									</>
								)}
							</dl>
						)}
						{selected && canCaptureImage && (
							<CheckboxControl
								label={__('Also attach a screenshot of it', 'wppilot')}
								checked={includeImage}
								onChange={setIncludeImage}
							/>
						)}
						{captureError && <Notice status="warning" isDismissible={false}>{captureError}</Notice>}
						<div className="wppilot-chat__confirm-actions">
							<Button variant="tertiary" onClick={onClose}>{__('Cancel', 'wppilot')}</Button>
							<Button
								variant="primary"
								onClick={() => void confirm()}
								disabled={!selected || capturing}
								isBusy={capturing}
							>
								{__('Add to message', 'wppilot')}
							</Button>
						</div>
					</div>
				</div>
			</div>
		</Modal>
	);
}

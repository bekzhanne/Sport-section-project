// Bold / italic buttons for the article text in admin/news_form.php.
// The text stays plain text: the buttons only wrap the selection in **…** (bold) or *…* (italic),
// which news_inline() in includes/news.php turns into <strong> / <em> on the public page.
document.addEventListener('DOMContentLoaded', () => {
    const textarea = document.getElementById('news-body');
    const toolbar = document.querySelector('.news-editor-toolbar');
    if (!textarea || !toolbar) return;

    const placeholders = { '**': 'bold text', '*': 'italic text' };

    // Is `text` already wrapped in exactly this marker? ("**x**" counts as bold, not as italic,
    // but "***x***" counts as both.)
    function isWrapped(text, marker) {
        if (text.length < marker.length * 2 + 1 || !text.startsWith(marker) || !text.endsWith(marker)) return false;
        if (marker === '*') {
            const bold = text.startsWith('**') && text.endsWith('**');
            const both = text.startsWith('***') && text.endsWith('***');
            return !bold || both;
        }
        return true;
    }

    // Replaces the selection, keeping the browser's undo history where supported.
    function replaceSelection(start, end, text) {
        textarea.focus();
        textarea.setSelectionRange(start, end);
        const ok = typeof document.execCommand === 'function' && document.execCommand('insertText', false, text);
        if (!ok) textarea.setRangeText(text, start, end, 'end');
    }

    function toggle(marker) {
        const { value } = textarea;
        let start = textarea.selectionStart;
        let end = textarea.selectionEnd;

        // Double-click often selects a trailing space; keep spaces outside the markers.
        while (start < end && /\s/.test(value[start])) start++;
        while (end > start && /\s/.test(value[end - 1])) end--;
        const selected = value.slice(start, end);
        const m = marker.length;

        if (selected === '') {
            // Nothing selected: insert a placeholder and select it so the editor can type over it.
            const placeholder = placeholders[marker];
            replaceSelection(start, end, marker + placeholder + marker);
            textarea.setSelectionRange(start + m, start + m + placeholder.length);
            return;
        }

        if (isWrapped(selected, marker)) {
            // The selection includes the markers: remove them.
            const inner = selected.slice(m, -m);
            replaceSelection(start, end, inner);
            textarea.setSelectionRange(start, start + inner.length);
        } else if (value.slice(start - m, start) === marker && value.slice(end, end + m) === marker
            && isWrapped(value.slice(start - m, end + m), marker)) {
            // The markers sit just outside the selection: remove them.
            replaceSelection(start - m, end + m, selected);
            textarea.setSelectionRange(start - m, end - m);
        } else {
            // Wrap each line on its own, keeping block prefixes ("## ", "> ", "- ", "1. ") outside the
            // markers so subtitles, quotes and lists are still recognised.
            const atLineStart = start === 0 || value[start - 1] === '\n';
            const wrapped = selected.split('\n').map((line, index) => {
                const pattern = index > 0 || atLineStart
                    ? /^(\s*(?:##\s+|>\s?|[-*]\s+|\d+[.)]\s+)?)(.*?)(\s*)$/
                    : /^(\s*)(.*?)(\s*)$/;
                const [, before, text, after] = line.match(pattern);
                return text === '' ? line : before + marker + text + marker + after;
            }).join('\n');
            replaceSelection(start, end, wrapped);
            textarea.setSelectionRange(start, start + wrapped.length);
        }
    }

    toolbar.addEventListener('mousedown', event => {
        // Keep the textarea focused so its selection is not lost.
        if (event.target.closest('[data-wrap]')) event.preventDefault();
    });

    toolbar.addEventListener('click', event => {
        const button = event.target.closest('[data-wrap]');
        if (button) toggle(button.dataset.wrap);
    });

    textarea.addEventListener('keydown', event => {
        if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) return;
        const key = event.key.toLowerCase();
        if (key === 'b' || key === 'i') {
            event.preventDefault();
            toggle(key === 'b' ? '**' : '*');
        }
    });
});

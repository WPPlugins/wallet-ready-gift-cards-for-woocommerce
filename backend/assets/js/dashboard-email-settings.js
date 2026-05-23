document.addEventListener('DOMContentLoaded', function () {
    // Email template placeholder text drag & drop features scripts 

    const tags = document.querySelectorAll('.wallregi-placeholder-tag');
    const placeholderContainer = document.querySelector('#wallregi_email_settings .placeholder_data');
    let draggedText = '';

    // Create toast element
    const toast = document.createElement('div');
    toast.id = 'wallregi-toast';
    toast.style.position = 'absolute';
    toast.style.top = '30px';
    toast.style.padding = '12px 20px';
    toast.style.backgroundColor = '#7d60a9';
    toast.style.color = '#fff';
    toast.style.borderRadius = '6px';
    toast.style.fontSize = '14px';
    toast.style.opacity = '0';
    toast.style.transition = 'opacity 0.3s ease';
    toast.style.zIndex = '9999';

    if (placeholderContainer) {
        placeholderContainer.appendChild(toast);
    } 

    function wallregiShowToast(message) {
        toast.textContent = message;
        toast.style.opacity = '1';

        setTimeout(() => {
            toast.style.opacity = '0';
        }, 2000);
    }

    // Handle drag
    tags.forEach(tag => {
        tag.addEventListener('dragstart', (e) => {
            draggedText = e.target.textContent;
            e.dataTransfer.setData('text/plain', draggedText);
        });

        // Copy on click
        tag.addEventListener('click', () => {
            const text = tag.textContent;
            const copyMessage = (typeof wallregi_dashboard_obj !== 'undefined' && wallregi_dashboard_obj.strings && wallregi_dashboard_obj.strings.placeholderCopied) 
                ? wallregi_dashboard_obj.strings.placeholderCopied.replace('%s', text)
                : 'Placeholder copied: ' + text;
            navigator.clipboard.writeText(text).then(() => {
                wallregiShowToast(copyMessage);
            });
        });
    });

    const subjectInput = document.getElementById('wallregi_email_subject');
    const headingInput = document.getElementById('wallregi_email_heading');
    const textareaFallback = document.querySelector('textarea[name="wallregi_email_body"]');

    function wallregiHandleDrop(input, e) {
        e.preventDefault();
        const dropText = e.dataTransfer.getData('text/plain');

        if (input === 'tinymce') {
            const editor = tinymce.get('wallregi_email_body');
            if (editor) {
                editor.execCommand('mceInsertContent', false, dropText);
            }
        } else if (input && input.selectionStart !== undefined) {
            const cursorPos = input.selectionStart;
            const textBefore = input.value.substring(0, cursorPos);
            const textAfter = input.value.substring(cursorPos);
            input.value = textBefore + dropText + textAfter;
        }
    }

    [subjectInput, headingInput, textareaFallback].forEach(input => {
        if (!input) return;

        input.addEventListener('dragover', (e) => e.preventDefault());
        input.addEventListener('drop', (e) => wallregiHandleDrop(input, e));
    });

    if (typeof tinymce !== 'undefined') {
        const tinymceInterval = setInterval(() => {
            const editor = tinymce.get('wallregi_email_body');
            if (editor && editor.initialized) {
                const editorDoc = editor.getDoc();

                editorDoc.addEventListener('dragover', (e) => e.preventDefault());
                editorDoc.addEventListener('drop', (e) => {
                    wallregiHandleDrop('tinymce', e);
                });

                clearInterval(tinymceInterval);
            }
        }, 500);
    }
    
});









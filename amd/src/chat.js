// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * HelpAI chat interface JavaScript.
 *
 * @module     block_helpai/chat
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getStrings} from 'core/str';
import Policy from 'core_ai/policy';
import PolicyModal from 'core_ai/policymodal';
import CustomEvents from 'core/custom_interaction_events';
import ModalEvents from 'core/modal_events';

const HISTORY_LIMIT = 20;

let courseid = 0;
let blockinstanceid = 0;
let userid = 0;
let requirepolicy = false;
let sending = false;
let historyOffset = 0;
let historyHasMore = false;
let loadingHistory = false;
let strings = {};

/**
 * Initialize the chat interface.
 *
 * @param {Object} config Configuration object with courseid, contextid, blockinstanceid, userid and requirepolicy
 */
export const init = async(config) => {
    courseid = parseInt(config.courseid, 10);
    blockinstanceid = parseInt(config.blockinstanceid, 10) || 0;
    userid = parseInt(config.userid, 10) || 0;
    requirepolicy = Boolean(config.requirepolicy);

    await loadStrings();

    const sendButton = document.getElementById('block-helpai-send');
    const input = document.getElementById('block-helpai-input');

    if (sendButton && input) {
        sendButton.addEventListener('click', () => {
            sendMessage();
        });

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });
    }

    const clearButton = document.getElementById('block-helpai-clear');
    if (clearButton) {
        clearButton.addEventListener('click', () => {
            clearHistory(clearButton);
        });
    }

    const loadOlderButton = document.getElementById('block-helpai-load-older');
    if (loadOlderButton) {
        loadOlderButton.addEventListener('click', () => {
            loadHistory(true);
        });
    }

    const quickActions = document.querySelectorAll('.block-helpai-quick-action');
    quickActions.forEach((button) => {
        button.addEventListener('click', () => {
            const question = button.dataset.question;
            if (question && input && !sending) {
                input.value = question;
                input.focus();
            }
        });
    });

    loadHistory(false);
};

/**
 * Load localised strings used by the chat UI.
 *
 * @return {Promise<void>}
 */
const loadStrings = async() => {
    const keys = [
        'aiusernotaccepted',
        'clearhistory',
        'confirmclearhistory',
        'errorloadinghistory',
        'historycleared',
        'loadoldermessages',
        'referencedpdfs',
        'thinking',
        'welcomemessage',
    ];
    const values = await getStrings(keys.map((key) => ({key, component: 'block_helpai'})));
    keys.forEach((key, index) => {
        strings[key] = values[index];
    });
};

/**
 * Ask the student to accept Moodle's AI usage policy when required.
 *
 * @return {Promise<boolean>} True when the request may continue.
 */
const ensurePolicyAccepted = async() => {
    if (!requirepolicy) {
        return true;
    }
    if (await Policy.getPolicyStatus(userid)) {
        return true;
    }

    return new Promise((resolve) => {
        PolicyModal.create().then((policyModal) => {
            let accepted = false;
            policyModal.getModal().on(CustomEvents.events.activate, policyModal.getActionSelector('save'), () => {
                accepted = true;
            });
            policyModal.getRoot().on(ModalEvents.hidden, async() => {
                if (!accepted) {
                    resolve(false);
                    return;
                }
                resolve(await Policy.getPolicyStatus(userid));
            });
            return true;
        }).catch((error) => {
            Notification.exception(error);
            resolve(false);
        });
    });
};

/**
 * Enable or disable the composer while a request is in flight.
 *
 * @param {boolean} busy Whether a request is running.
 */
const setSending = (busy) => {
    sending = busy;
    const sendButton = document.getElementById('block-helpai-send');
    const input = document.getElementById('block-helpai-input');
    const messagesContainer = document.getElementById('block-helpai-messages');
    if (sendButton) {
        sendButton.disabled = busy;
    }
    if (input) {
        input.disabled = busy;
    }
    if (messagesContainer) {
        messagesContainer.setAttribute('aria-busy', busy ? 'true' : 'false');
    }
};

/**
 * Send a message to the AI.
 *
 * @param {string|null} pendingquestion Question to send after policy acceptance.
 * @param {boolean} policyretry Whether this is the single retry after a policy error.
 */
const sendMessage = async(pendingquestion = null, policyretry = false) => {
    const input = document.getElementById('block-helpai-input');
    if (!input || (sending && !policyretry)) {
        return;
    }

    const question = pendingquestion !== null ? pendingquestion : input.value.trim();
    if (!question) {
        return;
    }

    setSending(true);

    const policyok = await ensurePolicyAccepted();
    if (!policyok) {
        addMessage(strings.aiusernotaccepted, 'error');
        setSending(false);
        return;
    }

    let userMessage = null;
    if (!policyretry) {
        userMessage = addMessage(question, 'user');
        input.value = '';
    }

    addLoadingMessage();

    Ajax.call([{
        methodname: 'block_helpai_process_question',
        args: {
            courseid: courseid,
            question: question,
            blockinstanceid: blockinstanceid,
        },
    }])[0].then((response) => {
        removeLoadingMessage();

        if (response.success) {
            addMessage(response.message, 'assistant');

            if (response.pdfs && response.pdfs.length > 0) {
                addPdfLinks(response.pdfs);
            }
            setSending(false);
            input.focus();
        } else if (!policyretry && response.message === strings.aiusernotaccepted) {
            sendMessage(question, true);
        } else {
            addMessage(response.message, 'error');
            setSending(false);
            input.focus();
        }

        return true;
    }).catch((error) => {
        removeLoadingMessage();
        if (userMessage) {
            userMessage.remove();
        }
        input.value = question;
        setSending(false);
        Notification.exception(error);
        input.focus();
    });
};

/**
 * Hide the welcome placeholder once the transcript has content.
 */
const hideWelcome = () => {
    const welcome = document.getElementById('block-helpai-welcome');
    if (welcome) {
        welcome.remove();
    }
};

/**
 * Restore the welcome placeholder after history is cleared.
 */
const showWelcome = () => {
    const messagesContainer = document.getElementById('block-helpai-messages');
    if (!messagesContainer || document.getElementById('block-helpai-welcome')) {
        return;
    }
    const welcome = document.createElement('div');
    welcome.className = 'block-helpai-welcome';
    welcome.id = 'block-helpai-welcome';
    welcome.textContent = strings.welcomemessage;
    messagesContainer.appendChild(welcome);
};

/**
 * Add a message to the chat.
 *
 * @param {string} text Message text
 * @param {string} type Message type (user, assistant, error)
 * @param {boolean} prepend Whether to insert at the top of the transcript
 * @return {HTMLElement} The created message element
 */
const addMessage = (text, type, prepend = false) => {
    const messagesContainer = document.getElementById('block-helpai-messages');
    hideWelcome();
    const messageDiv = document.createElement('div');
    messageDiv.className = `block-helpai-message block-helpai-message-${type}`;

    // Assistant messages use escaped markdown converted to a small HTML subset.
    if (type === 'assistant') {
        messageDiv.innerHTML = formatMessage(text);
    } else {
        messageDiv.textContent = text;
    }

    if (prepend) {
        const loadOlder = document.getElementById('block-helpai-load-older');
        const anchor = loadOlder ? loadOlder.nextSibling : messagesContainer.firstChild;
        messagesContainer.insertBefore(messageDiv, anchor);
    } else {
        messagesContainer.appendChild(messageDiv);
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }

    return messageDiv;
};

/**
 * Format message text with basic markdown support.
 *
 * @param {string} text The text to format
 * @return {string} HTML formatted text
 */
const formatMessage = (text) => {
    // Escape HTML first to prevent XSS.
    let formatted = text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    formatted = formatted.replace(/\*\*([^*]+?)\*\*/g, '<strong>$1</strong>');
    formatted = formatted.replace(/__([^_]+?)__/g, '<strong>$1</strong>');
    formatted = formatted.replace(/\*([^*<]+?)\*/g, '<em>$1</em>');
    formatted = formatted.replace(/_([^_<]+?)_/g, '<em>$1</em>');

    const lines = formatted.split('\n');
    const processedLines = [];

    for (let i = 0; i < lines.length; i++) {
        const line = lines[i].trim();
        if (line.startsWith('- ')) {
            processedLines.push('<li>' + line.substring(2) + '</li>');
        } else if (line === '') {
            processedLines.push('<br>');
        } else {
            processedLines.push(line + '<br>');
        }
    }

    formatted = processedLines.join('');
    formatted = formatted.replace(/(<li>.*?<\/li>)+/g, (match) => {
        return '<ul>' + match + '</ul>';
    });
    formatted = formatted.replace(/(<br>){2,}/g, '<br><br>');

    return formatted;
};

/**
 * Add PDF links to the chat.
 *
 * @param {Array} pdfs Array of PDF objects
 */
const addPdfLinks = (pdfs) => {
    const messagesContainer = document.getElementById('block-helpai-messages');
    const linksDiv = document.createElement('div');
    linksDiv.className = 'block-helpai-pdf-links';

    const title = document.createElement('div');
    title.className = 'block-helpai-pdf-links-title';
    title.textContent = strings.referencedpdfs;
    linksDiv.appendChild(title);

    pdfs.forEach((pdf) => {
        const link = document.createElement('a');
        link.href = M.cfg.wwwroot + '/mod/resource/view.php?id=' + pdf.cmid;
        link.className = 'block-helpai-pdf-link';
        link.textContent = pdf.name;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';

        const linkWrapper = document.createElement('div');
        linkWrapper.appendChild(link);
        linksDiv.appendChild(linkWrapper);
    });

    messagesContainer.appendChild(linksDiv);
    messagesContainer.scrollTop = messagesContainer.scrollHeight;
};

/**
 * Add a loading indicator.
 */
const addLoadingMessage = () => {
    const messagesContainer = document.getElementById('block-helpai-messages');
    hideWelcome();
    const loadingDiv = document.createElement('div');
    loadingDiv.className = 'block-helpai-message block-helpai-message-loading';
    loadingDiv.id = 'block-helpai-loading';
    loadingDiv.textContent = strings.thinking;

    messagesContainer.appendChild(loadingDiv);
    messagesContainer.scrollTop = messagesContainer.scrollHeight;
};

/**
 * Remove the loading indicator.
 */
const removeLoadingMessage = () => {
    const loadingDiv = document.getElementById('block-helpai-loading');
    if (loadingDiv) {
        loadingDiv.remove();
    }
};

/**
 * Show or hide the "load older messages" control.
 *
 * @param {boolean} visible Whether older messages remain.
 */
const setLoadOlderVisible = (visible) => {
    const button = document.getElementById('block-helpai-load-older');
    if (!button) {
        return;
    }
    button.hidden = !visible;
    button.classList.toggle('d-none', !visible);
    button.disabled = false;
};

/**
 * Load a page of chat history from the server.
 *
 * @param {boolean} older Whether to prepend the next older page.
 */
const loadHistory = (older) => {
    if (loadingHistory) {
        return;
    }
    loadingHistory = true;

    const loadOlderButton = document.getElementById('block-helpai-load-older');
    if (loadOlderButton) {
        loadOlderButton.disabled = true;
    }

    const offset = older ? historyOffset : 0;
    const messagesContainer = document.getElementById('block-helpai-messages');
    const previousHeight = messagesContainer ? messagesContainer.scrollHeight : 0;
    const previousTop = messagesContainer ? messagesContainer.scrollTop : 0;

    Ajax.call([{
        methodname: 'block_helpai_get_history',
        args: {
            courseid: courseid,
            limit: HISTORY_LIMIT,
            offset: offset,
        },
    }])[0].then((response) => {
        const items = response.history || [];
        if (!older) {
            historyOffset = items.length;
            items.forEach((item) => {
                addMessage(item.message, item.role);
            });
        } else if (items.length > 0) {
            historyOffset += items.length;
            for (let i = items.length - 1; i >= 0; i--) {
                addMessage(items[i].message, items[i].role, true);
            }
            if (messagesContainer) {
                messagesContainer.scrollTop = messagesContainer.scrollHeight - previousHeight + previousTop;
            }
        }

        historyHasMore = Boolean(response.hasmore);
        setLoadOlderVisible(historyHasMore);
        loadingHistory = false;
        return true;
    }).catch((error) => {
        loadingHistory = false;
        setLoadOlderVisible(historyHasMore);
        addMessage(strings.errorloadinghistory, 'error');
        Notification.exception(error);
    });
};

/**
 * Clear chat history after Moodle's confirmation modal.
 *
 * @param {HTMLElement} triggerElement Button that opened the dialogue.
 */
const clearHistory = (triggerElement) => {
    Notification.saveCancelPromise(
        strings.clearhistory,
        strings.confirmclearhistory,
        strings.clearhistory,
        {triggerElement: triggerElement}
    ).then(() => {
        return Ajax.call([{
            methodname: 'block_helpai_clear_history',
            args: {
                courseid: courseid,
            },
        }])[0];
    }).then((response) => {
        if (response && response.success) {
            const messagesContainer = document.getElementById('block-helpai-messages');
            messagesContainer.querySelectorAll(
                '.block-helpai-message, .block-helpai-pdf-links, .block-helpai-welcome'
            ).forEach((node) => {
                node.remove();
            });
            historyOffset = 0;
            historyHasMore = false;
            setLoadOlderVisible(false);
            showWelcome();
            addMessage(strings.historycleared, 'assistant');
        }
        return true;
    }).catch((error) => {
        // Cancel and dismiss reject the promise; ignore those.
        if (error) {
            Notification.exception(error);
        }
    });
};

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
 * HelpAI schemas interface JavaScript.
 *
 * @module     block_helpai/schemas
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

let courseid = 0;
let userid = 0;
let requirepolicy = false;
let canregenerate = false;
let strings = {};
let pdfsLoaded = false;

/**
 * Initialize the schemas interface.
 *
 * @param {Object} config Configuration object with courseid, contextid, userid, requirepolicy and canregenerate
 */
export const init = async(config) => {
    courseid = parseInt(config.courseid, 10);
    userid = parseInt(config.userid, 10) || 0;
    requirepolicy = Boolean(config.requirepolicy);
    canregenerate = Boolean(config.canregenerate);

    await loadStrings();
    setupTabSwitching();

    const schemasSection = document.querySelector('[data-section="schemas"]');
    if (schemasSection && schemasSection.classList.contains('active')) {
        loadPdfsList();
    }

    const closeButton = document.getElementById('block-helpai-close-schema');
    if (closeButton) {
        closeButton.addEventListener('click', () => {
            closeSchemaViewer();
        });
    }
};

/**
 * Load localised strings used by the schemas UI.
 *
 * @return {Promise<void>}
 */
const loadStrings = async() => {
    const keys = [
        'aiusernotaccepted',
        'errorloadingpdfs',
        'generate_schema',
        'generated_on',
        'generating_schema',
        'loading_pdfs',
        'no_pdfs_in_course',
        'regenerate_schema',
        'schema_for',
        'schema_generation_failed',
        'view_schema',
    ];
    const values = await getStrings(keys.map((key) => ({key, component: 'block_helpai'})));
    keys.forEach((key, index) => {
        strings[key] = values[index];
    });
};

/**
 * Replace a container's children with a single status element.
 *
 * @param {HTMLElement} container Target container.
 * @param {string} className Status class name.
 * @param {string} text Status text.
 */
const setStatus = (container, className, text) => {
    container.replaceChildren();
    const status = document.createElement('div');
    status.className = className;
    status.textContent = text;
    container.appendChild(status);
};

/**
 * Activate a tab and its panel.
 *
 * @param {HTMLElement} tab Tab button to activate.
 */
const activateTab = (tab) => {
    const tabs = document.querySelectorAll('.block-helpai-tab');
    tabs.forEach((item) => {
        const selected = item === tab;
        item.classList.toggle('active', selected);
        item.setAttribute('aria-selected', selected ? 'true' : 'false');
        item.setAttribute('tabindex', selected ? '0' : '-1');
    });

    const targetTab = tab.dataset.tab;
    const sections = document.querySelectorAll('.block-helpai-section');
    sections.forEach((section) => {
        const active = section.dataset.section === targetTab;
        section.classList.toggle('active', active);
        section.hidden = !active;
    });

    if (targetTab === 'schemas' && !pdfsLoaded) {
        loadPdfsList();
    }
};

/**
 * Set up tab switching functionality.
 */
const setupTabSwitching = () => {
    const tablist = document.querySelector('.block-helpai-tabs');
    const tabs = Array.from(document.querySelectorAll('.block-helpai-tab'));

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            activateTab(tab);
        });
    });

    if (!tablist) {
        return;
    }

    tablist.addEventListener('keydown', (event) => {
        const currentIndex = tabs.indexOf(document.activeElement);
        if (currentIndex < 0) {
            return;
        }

        let nextIndex = currentIndex;
        if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
            nextIndex = (currentIndex + 1) % tabs.length;
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
            nextIndex = (currentIndex - 1 + tabs.length) % tabs.length;
        } else if (event.key === 'Home') {
            nextIndex = 0;
        } else if (event.key === 'End') {
            nextIndex = tabs.length - 1;
        } else {
            return;
        }

        event.preventDefault();
        tabs[nextIndex].focus();
        activateTab(tabs[nextIndex]);
    });
};

/**
 * Load the list of PDFs in the course.
 */
const loadPdfsList = () => {
    const listContainer = document.getElementById('block-helpai-schemas-list');
    if (!listContainer) {
        return;
    }

    setStatus(listContainer, 'block-helpai-loading', strings.loading_pdfs);

    Ajax.call([{
        methodname: 'block_helpai_get_course_pdfs',
        args: {
            courseid: courseid,
        },
    }])[0].then((response) => {
        pdfsLoaded = true;
        if (response.pdfs && response.pdfs.length > 0) {
            renderPdfsList(response.pdfs);
        } else {
            setStatus(listContainer, 'block-helpai-no-pdfs', strings.no_pdfs_in_course);
        }
        return true;
    }).catch((error) => {
        pdfsLoaded = false;
        setStatus(listContainer, 'block-helpai-error', strings.errorloadingpdfs);
        Notification.exception(error);
    });
};

/**
 * Render the list of PDFs with their schema status.
 *
 * @param {Array} pdfs Array of PDF objects
 */
const renderPdfsList = (pdfs) => {
    const listContainer = document.getElementById('block-helpai-schemas-list');
    listContainer.replaceChildren();

    pdfs.forEach((pdf) => {
        const pdfItem = document.createElement('div');
        pdfItem.className = 'block-helpai-pdf-item';

        const pdfName = document.createElement('div');
        pdfName.className = 'block-helpai-pdf-name';
        pdfName.textContent = pdf.name;
        pdfItem.appendChild(pdfName);

        const pdfFilename = document.createElement('div');
        pdfFilename.className = 'block-helpai-pdf-filename';
        pdfFilename.textContent = pdf.filename;
        pdfItem.appendChild(pdfFilename);

        const pdfActions = document.createElement('div');
        pdfActions.className = 'block-helpai-pdf-actions';

        if (pdf.hasschema) {
            const viewButton = document.createElement('button');
            viewButton.type = 'button';
            viewButton.className = 'btn btn-sm btn-primary';
            viewButton.textContent = strings.view_schema;
            viewButton.addEventListener('click', () => {
                viewSchema(pdf.cmid, pdf.name);
            });
            pdfActions.appendChild(viewButton);

            if (canregenerate) {
                const regenButton = document.createElement('button');
                regenButton.type = 'button';
                regenButton.className = 'btn btn-sm btn-secondary';
                regenButton.textContent = strings.regenerate_schema;
                regenButton.addEventListener('click', () => {
                    generateSchema(pdf.cmid, pdf.name, false, true);
                });
                pdfActions.appendChild(regenButton);
            }
        } else {
            const generateButton = document.createElement('button');
            generateButton.type = 'button';
            generateButton.className = 'btn btn-sm btn-primary';
            generateButton.textContent = strings.generate_schema;
            generateButton.addEventListener('click', () => {
                generateSchema(pdf.cmid, pdf.name);
            });
            pdfActions.appendChild(generateButton);
        }

        pdfItem.appendChild(pdfActions);
        listContainer.appendChild(pdfItem);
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
 * Generate a schema for a PDF.
 *
 * @param {number} cmid Course module ID
 * @param {string} pdfname PDF name
 * @param {boolean} policyretry Whether this is the single retry after a policy error.
 * @param {boolean} regenerate Whether to force regeneration of an existing schema.
 */
const generateSchema = async(cmid, pdfname, policyretry = false, regenerate = false) => {
    const policyok = await ensurePolicyAccepted();
    if (!policyok) {
        Notification.addNotification({
            message: strings.aiusernotaccepted,
            type: 'error',
        });
        return;
    }

    const listContainer = document.getElementById('block-helpai-schemas-list');

    const loadingDiv = document.createElement('div');
    loadingDiv.className = 'block-helpai-generating';
    loadingDiv.id = 'generating-' + cmid;
    const loadingName = document.createElement('strong');
    loadingName.textContent = pdfname;
    loadingDiv.appendChild(loadingName);
    loadingDiv.appendChild(document.createElement('br'));
    loadingDiv.appendChild(document.createTextNode(strings.generating_schema));

    listContainer.insertBefore(loadingDiv, listContainer.firstChild);

    Ajax.call([{
        methodname: 'block_helpai_generate_schema',
        args: {
            courseid: courseid,
            cmid: cmid,
            regenerate: Boolean(regenerate),
        },
    }])[0].then((response) => {
        const loadingElement = document.getElementById('generating-' + cmid);
        if (loadingElement) {
            loadingElement.remove();
        }

        if (response.success) {
            displaySchema(pdfname, response.outline, response.timecreated);

            setTimeout(() => {
                loadPdfsList();
            }, 500);
        } else if (!policyretry && response.error === strings.aiusernotaccepted) {
            generateSchema(cmid, pdfname, true, regenerate);
        } else {
            Notification.addNotification({
                message: response.error || strings.schema_generation_failed,
                type: 'error',
            });
        }
        return true;
    }).catch((error) => {
        const loadingElement = document.getElementById('generating-' + cmid);
        if (loadingElement) {
            loadingElement.remove();
        }
        Notification.exception(error);
    });
};

/**
 * View an existing schema.
 *
 * @param {number} cmid Course module ID
 * @param {string} pdfname PDF name
 */
const viewSchema = (cmid, pdfname) => {
    Ajax.call([{
        methodname: 'block_helpai_get_schema',
        args: {
            courseid: courseid,
            cmid: cmid,
        },
    }])[0].then((response) => {
        if (response.success) {
            displaySchema(pdfname, response.outline, response.timecreated);
        } else {
            Notification.addNotification({
                message: strings.schema_generation_failed,
                type: 'error',
            });
        }
        return true;
    }).catch((error) => {
        Notification.exception(error);
    });
};

/**
 * Display a schema in the viewer.
 *
 * @param {string} pdfname PDF name
 * @param {string} outline Schema content
 * @param {number} timecreated Creation timestamp
 */
const displaySchema = (pdfname, outline, timecreated) => {
    const viewer = document.getElementById('block-helpai-schema-viewer');
    const listContainer = document.getElementById('block-helpai-schemas-list');
    const titleElement = document.getElementById('block-helpai-schema-title');
    const dateElement = document.getElementById('block-helpai-schema-date');
    const contentElement = document.getElementById('block-helpai-schema-content');

    if (!viewer || !titleElement || !dateElement || !contentElement) {
        return;
    }

    titleElement.textContent = strings.schema_for.replace('{$a}', pdfname);

    const date = new Date(timecreated * 1000);
    const dateString = date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
    dateElement.textContent = strings.generated_on.replace('{$a}', dateString);

    // Outline HTML is produced from escaped markdown.
    contentElement.innerHTML = formatMarkdown(outline);

    listContainer.classList.add('d-none');
    listContainer.hidden = true;
    viewer.classList.remove('d-none');
    viewer.hidden = false;
};

/**
 * Close the schema viewer.
 */
const closeSchemaViewer = () => {
    const viewer = document.getElementById('block-helpai-schema-viewer');
    const listContainer = document.getElementById('block-helpai-schemas-list');

    if (viewer && listContainer) {
        viewer.classList.add('d-none');
        viewer.hidden = true;
        listContainer.classList.remove('d-none');
        listContainer.hidden = false;
    }
};

/**
 * Format markdown text to HTML.
 *
 * @param {string} text Markdown text
 * @return {string} HTML formatted text
 */
const formatMarkdown = (text) => {
    let formatted = text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    const lines = formatted.split('\n');
    const output = [];
    let inList = false;
    let listType = null;

    for (let i = 0; i < lines.length; i++) {
        let line = lines[i];

        if (line.match(/^###\s+/)) {
            if (inList) {
                output.push(`</${listType}>`);
                inList = false;
            }
            line = '<h5>' + line.replace(/^###\s+/, '') + '</h5>';
        } else if (line.match(/^##\s+/)) {
            if (inList) {
                output.push(`</${listType}>`);
                inList = false;
            }
            line = '<h4>' + line.replace(/^##\s+/, '') + '</h4>';
        } else if (line.match(/^#\s+/)) {
            if (inList) {
                output.push(`</${listType}>`);
                inList = false;
            }
            line = '<h3>' + line.replace(/^#\s+/, '') + '</h3>';
        } else if (line.match(/^\d+\.\s+/)) {
            if (!inList || listType !== 'ol') {
                if (inList) {
                    output.push(`</${listType}>`);
                }
                output.push('<ol>');
                inList = true;
                listType = 'ol';
            }
            line = '<li>' + line.replace(/^\d+\.\s+/, '') + '</li>';
        } else if (line.match(/^[-*]\s+/)) {
            if (!inList || listType !== 'ul') {
                if (inList) {
                    output.push(`</${listType}>`);
                }
                output.push('<ul>');
                inList = true;
                listType = 'ul';
            }
            line = '<li>' + line.replace(/^[-*]\s+/, '') + '</li>';
        } else if (line.trim() === '') {
            if (inList) {
                output.push(`</${listType}>`);
                inList = false;
                listType = null;
            }
            line = '<br>';
        } else if (line.trim() !== '') {
            if (inList) {
                output.push(`</${listType}>`);
                inList = false;
                listType = null;
            }
            line = '<p>' + line + '</p>';
        }

        output.push(line);
    }

    if (inList) {
        output.push(`</${listType}>`);
    }

    formatted = output.join('\n');

    formatted = formatted.replace(/\*\*([^*]+?)\*\*/g, '<strong>$1</strong>');
    formatted = formatted.replace(/__([^_]+?)__/g, '<strong>$1</strong>');
    formatted = formatted.replace(/\*([^*<]+?)\*/g, '<em>$1</em>');
    formatted = formatted.replace(/_([^_<]+?)_/g, '<em>$1</em>');

    return formatted;
};

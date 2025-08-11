/**
 * GT Mention Tracker Admin Interface
 * 
 * Main entry point for the admin interface components
 */

import { render } from '@wordpress/element';
import './style.scss';

// Initialize private APIs access for DataViews
if (window.wp && window.wp.privateApis) {
    window.wp.privateApis.allowExperimentalAPI = true;
}
import MentionsDataView from './components/MentionsDataView';
import AuthorsDataView from './components/AuthorsDataView';
import SettingsPage from './components/SettingsPage';
import ImportPage from './components/ImportPage';

// Initialize DataViews when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    // Mentions DataView
    const mentionsContainer = document.getElementById('gt-mentions-dataview');
    if (mentionsContainer) {
        render(<MentionsDataView />, mentionsContainer);
    }

    // Authors DataView
    const authorsContainer = document.getElementById('gt-authors-dataview');
    if (authorsContainer) {
        render(<AuthorsDataView />, authorsContainer);
    }

    // Settings Page
    const settingsContainer = document.getElementById('gt-settings-app');
    if (settingsContainer) {
        render(<SettingsPage />, settingsContainer);
    }

    // Import Page
    const importContainer = document.getElementById('gt-import-app');
    if (importContainer) {
        render(<ImportPage />, importContainer);
    }
});
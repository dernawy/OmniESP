import './stimulus_bootstrap.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.css';
import './styles/authentication.css';

import './styles/modules/feature-catalog/feature-catalog-dashboard.css';
import './styles/modules/feature-catalog/feature-category-admin.css';
import './styles/modules/feature-catalog/feature-definition-admin.css';
import './styles/modules/feature-catalog/feature-parameter-admin.css';
import './styles/modules/feature-catalog/feature-dependency-admin.css';
import './styles/modules/feature-catalog/feature-provider-admin.css';

import './styles/modules/project/project-workspace.css';
import './styles/modules/project/project-detail.css';
import './styles/modules/project/project-workspace.css';

import './styles/modules/firmware/firmware.css';

import './styles/modules/admin/project/project-index.css';
import './styles/modules/admin/project/project-detail.css';
import './styles/modules/admin/project/project-access.css';
import './styles/modules/admin/device/device-index.css';
import './styles/modules/admin/device/device-form.css';
import './styles/modules/admin/device/device-detail.css';

import './styles/modules/library/library-workspace.css';

import './styles/modules/build/build-monitor.css';
import './controllers/modules/build/build-monitor.js';

import './controllers/modules/firmware/partition-table-editor.js';
import './controllers/modules/firmware/firmware-progress.js';
import './controllers/modules/firmware/platform-board-selector.js';
import './controllers/modules/firmware/build-flag-selector.js';


import './controllers/modules/admin/project-admin-actions.js';
import './controllers/modules/admin/device/device-admin-actions.js';

console.log('This log comes from assets/app.js - welcome to AssetMapper! 🎉');

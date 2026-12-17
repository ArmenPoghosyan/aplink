// The app's data, in one place for every page. /init fills it when the app
// starts (see the app module), and the pages only ever read it from here.
import { createStore } from 'vuex';
import activity from './modules/activity';
import app from './modules/app';
import automations from './modules/automations';
import boards from './modules/boards';
import catalog from './modules/catalog';
import devices from './modules/devices';
import history from './modules/history';
import homes from './modules/homes';
import readings from './modules/readings';
import runs from './modules/runs';

export default createStore({
    modules: { activity, app, automations, boards, catalog, devices, history, homes, readings, runs },

    // While developing, a change made outside a mutation throws
    strict: import.meta.env.DEV,
});

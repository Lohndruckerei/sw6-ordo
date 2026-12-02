import { designState, stateLabel } from '../../constants';

/**
 * Positionsstatus als Design-Baustein lo-status; Name in der Sprache der Administration (stateLabel).
 */
export default {
    template: `<lo-status v-if="state" :state="kind" :label="label" />`,

    props: {
        state: { type: Object, required: false, default: null },
    },

    computed: {
        kind() {
            return designState(this.state?.technicalName);
        },
        label() {
            return stateLabel(this, this.state);
        },
    },
};

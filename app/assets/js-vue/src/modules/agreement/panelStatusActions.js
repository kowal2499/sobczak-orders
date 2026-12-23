import {
    canApplyTransition,
    TRANSITION_RESTORE,
    TRANSITION_START_PRODUCTION,
    TRANSITION_TO_ARCHIVE,
    TRANSITION_TO_TRASH,
    TRANSITION_TO_WAREHOUSE,
} from './statusTransitions'

// Production start opens its own form (schedule) instead of a confirmation.
const ACTIONS = [
    {
        transition: TRANSITION_START_PRODUCTION,
        labelKey: 'startProduction',
        icon: 'fa fa-play',
        variant: 'primary',
        opensForm: true,
    },
    {
        transition: TRANSITION_TO_WAREHOUSE,
        labelKey: 'setWarehouseStatus',
        confirmKey: 'setAsWarehoused',
        icon: 'fa fa-archive',
        variant: 'outline-primary',
    },
    {
        transition: TRANSITION_TO_ARCHIVE,
        labelKey: 'setArchivedStatus',
        confirmKey: 'agreement_line_list.setAsArchived',
        icon: 'fa fa-archive',
        variant: 'outline-primary',
    },
    {
        transition: TRANSITION_TO_TRASH,
        labelKey: 'agreement_line_list.trashOrder',
        confirmKey: 'agreement_line_list.trashConfirmQuestion',
        icon: 'fa fa-trash',
        variant: 'outline-danger',
    },
    {
        transition: TRANSITION_RESTORE,
        labelKey: 'restoreOrder',
        confirmKey: 'areYouSureToRestoreOrder',
        icon: 'fa fa-undo',
        variant: 'outline-primary',
    },
]

export function panelStatusActions(user, statusInfo, { dirty }) {
    if (!statusInfo) {
        return []
    }

    return ACTIONS
        .filter(action => canApplyTransition(user, statusInfo, action.transition))
        .map(action => ({ opensForm: false, ...action, disabled: Boolean(dirty) }))
}

export function statusChangeError(error, fallback) {
    return (error && error.response && error.response.data && error.response.data.error) || fallback
}

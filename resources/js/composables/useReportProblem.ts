import { reactive } from 'vue';

/** Opens the "Something looks wrong" dialog (mounted once in the layout), like the shortcuts cheat sheet. */
export const reportState = reactive({ open: false });

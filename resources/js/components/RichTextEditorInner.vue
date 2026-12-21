<script setup lang="ts">
import Placeholder from '@tiptap/extension-placeholder';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import {
    Bold,
    Heading2,
    Italic,
    Link2,
    List,
    ListOrdered,
    Quote,
    Redo2,
    Underline as UnderlineIcon,
    Undo2,
} from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { asHtml, isEmptyHtml } from '@/lib/richtext';

const props = defineProps<{
    modelValue: string | null | undefined;
    id?: string;
    label?: string;
    placeholder?: string;
    minHeight?: string;
    invalid?: boolean;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

let lastEmitted: string | null = props.modelValue ?? null;

const editor = useEditor({
    content: asHtml(props.modelValue),
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3] },
            codeBlock: false,
            code: false,
            horizontalRule: false,
            link: {
                openOnClick: false,
                autolink: true,
                HTMLAttributes: {
                    rel: 'noopener noreferrer nofollow',
                    target: '_blank',
                },
            },
        }),
        Placeholder.configure({ placeholder: props.placeholder ?? '' }),
    ],
    editorProps: {
        attributes: {
            class: 'rich rich-editor-content',
            role: 'textbox',
            'aria-multiline': 'true',
            ...(props.id ? { id: props.id } : {}),
            ...(props.label ? { 'aria-label': props.label } : {}),
        },
    },
    onUpdate: ({ editor }) => {
        const html = editor.getHTML();
        lastEmitted = isEmptyHtml(html) ? null : html;
        emit('update:modelValue', lastEmitted);
    },
});

// Content set from outside (a recipe import, a form reset) — but never echo our own typing back.
watch(
    () => props.modelValue,
    (value) => {
        if ((value ?? null) === lastEmitted) return;
        lastEmitted = value ?? null;
        editor.value?.commands.setContent(asHtml(value), {
            emitUpdate: false,
        });
    },
);

onBeforeUnmount(() => editor.value?.destroy());

// ── link editing without window.prompt ────────────────────────────────────
const linkOpen = ref(false);
const linkUrl = ref('');
const linkInput = ref<HTMLInputElement | null>(null);

function openLink() {
    linkUrl.value = editor.value?.getAttributes('link').href ?? '';
    linkOpen.value = true;
    nextTick(() => linkInput.value?.focus());
}

function applyLink() {
    const chain = editor.value?.chain().focus().extendMarkRange('link');
    let url = linkUrl.value.trim();
    if (!url) {
        chain?.unsetLink().run();
    } else {
        if (!/^(https?:\/\/|mailto:|tel:)/i.test(url)) url = `https://${url}`;
        if (
            editor.value?.state.selection.empty &&
            !editor.value.isActive('link')
        ) {
            // Nothing selected: insert the address itself as a clickable link.
            chain
                ?.insertContent({
                    type: 'text',
                    text: url,
                    marks: [{ type: 'link', attrs: { href: url } }],
                })
                .run();
        } else {
            chain?.setLink({ href: url }).run();
        }
    }
    linkOpen.value = false;
}

const btn =
    'inline-flex h-10 w-10 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-40 sm:h-8 sm:w-8';
</script>

<template>
    <div
        class="rounded-md border bg-background focus-within:ring-2 focus-within:ring-ring"
        :class="{ 'border-destructive': invalid }"
    >
        <div
            v-if="editor"
            class="flex flex-wrap items-center gap-0.5 border-b px-1 py-1"
            role="toolbar"
            aria-label="Formatting"
        >
            <button
                type="button"
                @mousedown.prevent
                :class="[
                    btn,
                    editor.isActive('bold') && 'bg-accent text-foreground',
                ]"
                aria-label="Bold"
                title="Bold (Ctrl+B)"
                :aria-pressed="editor.isActive('bold')"
                @click="editor.chain().focus().toggleBold().run()"
            >
                <Bold class="size-4" />
            </button>
            <button
                type="button"
                @mousedown.prevent
                :class="[
                    btn,
                    editor.isActive('italic') && 'bg-accent text-foreground',
                ]"
                aria-label="Italic"
                title="Italic (Ctrl+I)"
                :aria-pressed="editor.isActive('italic')"
                @click="editor.chain().focus().toggleItalic().run()"
            >
                <Italic class="size-4" />
            </button>
            <button
                type="button"
                @mousedown.prevent
                :class="[
                    btn,
                    editor.isActive('underline') && 'bg-accent text-foreground',
                ]"
                aria-label="Underline"
                title="Underline (Ctrl+U)"
                :aria-pressed="editor.isActive('underline')"
                @click="editor.chain().focus().toggleUnderline().run()"
            >
                <UnderlineIcon class="size-4" />
            </button>
            <span class="mx-1 h-5 w-px bg-border" aria-hidden="true" />
            <button
                type="button"
                @mousedown.prevent
                :class="[
                    btn,
                    editor.isActive('heading') && 'bg-accent text-foreground',
                ]"
                aria-label="Heading"
                title="Heading"
                :aria-pressed="editor.isActive('heading')"
                @click="
                    editor.chain().focus().toggleHeading({ level: 3 }).run()
                "
            >
                <Heading2 class="size-4" />
            </button>
            <button
                type="button"
                @mousedown.prevent
                :class="[
                    btn,
                    editor.isActive('bulletList') &&
                        'bg-accent text-foreground',
                ]"
                aria-label="Bulleted list"
                title="Bulleted list"
                :aria-pressed="editor.isActive('bulletList')"
                @click="editor.chain().focus().toggleBulletList().run()"
            >
                <List class="size-4" />
            </button>
            <button
                type="button"
                @mousedown.prevent
                :class="[
                    btn,
                    editor.isActive('orderedList') &&
                        'bg-accent text-foreground',
                ]"
                aria-label="Numbered list"
                title="Numbered list"
                :aria-pressed="editor.isActive('orderedList')"
                @click="editor.chain().focus().toggleOrderedList().run()"
            >
                <ListOrdered class="size-4" />
            </button>
            <button
                type="button"
                @mousedown.prevent
                :class="[
                    btn,
                    editor.isActive('blockquote') &&
                        'bg-accent text-foreground',
                ]"
                aria-label="Quote"
                title="Quote"
                :aria-pressed="editor.isActive('blockquote')"
                @click="editor.chain().focus().toggleBlockquote().run()"
            >
                <Quote class="size-4" />
            </button>
            <button
                type="button"
                @mousedown.prevent
                :class="[
                    btn,
                    editor.isActive('link') && 'bg-accent text-foreground',
                ]"
                aria-label="Link"
                title="Link"
                :aria-pressed="editor.isActive('link')"
                @click="openLink"
            >
                <Link2 class="size-4" />
            </button>
            <span class="mx-1 h-5 w-px bg-border" aria-hidden="true" />
            <button
                type="button"
                @mousedown.prevent
                :class="btn"
                aria-label="Undo"
                title="Undo"
                :disabled="!editor.can().undo()"
                @click="editor.chain().focus().undo().run()"
            >
                <Undo2 class="size-4" />
            </button>
            <button
                type="button"
                @mousedown.prevent
                :class="btn"
                aria-label="Redo"
                title="Redo"
                :disabled="!editor.can().redo()"
                @click="editor.chain().focus().redo().run()"
            >
                <Redo2 class="size-4" />
            </button>
        </div>

        <form
            v-if="linkOpen"
            class="flex items-center gap-2 border-b px-2 py-2"
            @submit.prevent="applyLink"
        >
            <input
                ref="linkInput"
                v-model="linkUrl"
                type="text"
                inputmode="url"
                autocomplete="off"
                placeholder="https://example.com (empty removes the link)"
                aria-label="Link address"
                class="min-w-0 flex-1 rounded-md border bg-background px-2 py-1.5 text-base sm:text-sm"
                @keydown.esc.prevent="linkOpen = false"
            />
            <button
                type="submit"
                class="rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground"
            >
                Apply
            </button>
            <button
                type="button"
                class="rounded-md px-2 py-1.5 text-sm text-muted-foreground hover:bg-accent"
                @click="linkOpen = false"
            >
                Cancel
            </button>
        </form>

        <EditorContent
            :editor="editor"
            class="px-3 py-2 text-base"
            :style="{ minHeight: minHeight ?? '9rem' }"
        />
    </div>
</template>

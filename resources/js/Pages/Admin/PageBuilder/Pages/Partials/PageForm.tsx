import { Link } from '@inertiajs/react'
import { useCallback, useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react'
import LazyProductDescriptionEditor from '@/Components/Admin/Catalog/LazyProductDescriptionEditor'
import { classicEditorBlockReason, uploadClassicPageImage } from './classicEditorSubmission'
import SeoFormSection from '@/Components/Admin/Seo/SeoFormSection'

import type {
    PageContentMode,
    PageFormOptions,
    PageFormValues,
    PageLayout,
} from '@/types/page-builder'

interface Props {
    data: PageFormValues
    options: PageFormOptions
    errors: Partial<Record<string, string>>
    processing: boolean
    submitLabel: string
    pageId: number | null
    featuredImage: string | null
    onChange: <K extends keyof PageFormValues>(key: K, value: PageFormValues[K]) => void
    onSubmit: (event: FormEvent<HTMLFormElement>) => void
}

export default function PageForm({
    data,
    options,
    errors,
    processing,
    submitLabel,
    pageId,
    featuredImage,
    onChange,
    onSubmit,
}: Props) {
    const formRef = useRef<HTMLFormElement>(null)
    const pendingUploads = useRef(0)
    const [uploadCount, setUploadCount] = useState(0)
    const [editorError, setEditorError] = useState('')
    const [editorReady, setEditorReady] = useState(false)

    const upload = useCallback(async (file: File) => {
        pendingUploads.current++
        setUploadCount(pendingUploads.current)
        try {
            return await uploadClassicPageImage(file, route('admin.pages.classic-media.store'))
        } finally {
            pendingUploads.current--
            setUploadCount(pendingUploads.current)
        }
    }, [])

    useEffect(() => {
        const element = formRef.current
        if (!element) return
        const sync = () => setEditorReady(classicEditorBlockReason(element, 0) === null)
        const observer = new MutationObserver(sync)
        observer.observe(element, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ['data-product-editor-state', 'data-editor-mode', 'contenteditable'],
        })
        sync()
        return () => observer.disconnect()
    }, [data.content_mode])

    useEffect(() => {
        const element = formRef.current
        if (!element) return
        element.inert = processing
        return () => { element.inert = false }
    }, [processing])

    const changeMode = (value: PageContentMode) => {
        if (processing || value === data.content_mode) return
        if (data.content_mode === 'classic' && formRef.current) {
            // A loading or failed editor may be left without changing its stored HTML.
            const reason = classicEditorBlockReason(formRef.current, pendingUploads.current, true)
            if (reason) {
                setEditorError(reason)
                return
            }
        }
        setEditorError('')
        onChange('content_mode', value)
    }

    const submit = (event: FormEvent<HTMLFormElement>) => {
        if (processing) {
            event.preventDefault()
            return
        }
        if (data.content_mode === 'classic') {
            const reason = classicEditorBlockReason(event.currentTarget, pendingUploads.current)
            if (reason) {
                event.preventDefault()
                setEditorError(reason)
                return
            }
        }
        setEditorError('')
        onSubmit(event)
    }

    return (
        <form ref={formRef} onSubmit={submit} className="space-y-6">
            <div className="grid gap-6 lg:grid-cols-3">
                <div className="min-w-0 space-y-6 lg:col-span-2">
                    <section className={sectionClass}>
                        <h2 className="mb-5 text-lg font-semibold text-neutral-900 dark:text-neutral-100">
                            Page Details
                        </h2>

                        <div className="space-y-5">
                            <Field label="Title" error={errors.title}>
                                <input
                                    type="text"
                                    value={data.title}
                                    onChange={(event) => onChange('title', event.target.value)}
                                    className={inputClass}
                                    required
                                    maxLength={255}
                                />
                            </Field>

                            <Field
                                label="Slug"
                                hint="Leave blank to generate it automatically from the title."
                                error={errors.slug}
                            >
                                <input
                                    type="text"
                                    value={data.slug}
                                    onChange={(event) => onChange('slug', event.target.value)}
                                    className={inputClass}
                                    maxLength={255}
                                />
                            </Field>
                        </div>
                    </section>

                    <section className={sectionClass}>
                        <div className="mb-5">
                            <h2 className="text-lg font-semibold text-neutral-900 dark:text-neutral-100">
                                Content Mode
                            </h2>

                            <p className="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                                Choose how this page should be rendered. Switching modes does not
                                delete content from the other mode.
                            </p>
                        </div>

                        {errors.content_mode && (
                            <p className="mb-4 text-sm text-red-600">{errors.content_mode}</p>
                        )}

                        <div
                            className="grid gap-4 sm:grid-cols-2"
                            role="radiogroup"
                            aria-label="Page content mode"
                        >
                            {options.content_modes.map((option) => {
                                const value = option.value as PageContentMode
                                const selected = data.content_mode === value

                                return (
                                    <label
                                        key={option.value}
                                        className={[
                                            'cursor-pointer rounded-xl border p-5 transition',
                                            selected
                                                ? 'border-neutral-900 bg-neutral-50 ring-1 ring-neutral-900 dark:border-neutral-100 dark:bg-neutral-900 dark:ring-neutral-100'
                                                : 'border-neutral-200 bg-white hover:border-neutral-400 dark:border-neutral-800 dark:bg-neutral-950 dark:hover:border-neutral-600',
                                        ].join(' ')}
                                    >
                                        <input
                                            type="radio"
                                            name="content_mode"
                                            value={value}
                                            checked={selected}
                                            onChange={() => changeMode(value)}
                                            className="sr-only"
                                        />

                                        <div className="flex items-start gap-3">
                                            <span
                                                aria-hidden="true"
                                                className={[
                                                    'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border',
                                                    selected
                                                        ? 'border-neutral-900 dark:border-neutral-100'
                                                        : 'border-neutral-300 dark:border-neutral-700',
                                                ].join(' ')}
                                            >
                                                {selected && (
                                                    <span className="h-2.5 w-2.5 rounded-full bg-neutral-900 dark:bg-neutral-100" />
                                                )}
                                            </span>

                                            <span>
                                                <span className="block text-sm font-semibold text-neutral-900 dark:text-neutral-100">
                                                    {option.label}
                                                </span>

                                                <span className="mt-1 block text-sm leading-6 text-neutral-500 dark:text-neutral-400">
                                                    {value === 'classic'
                                                        ? 'Create a traditional page with normal page content and a featured image.'
                                                        : 'Build the page from reusable, structured storefront sections.'}
                                                </span>
                                            </span>
                                        </div>
                                    </label>
                                )
                            })}
                        </div>
                    </section>

                    <PageLayoutSelector
                        value={data.layout}
                        error={errors.layout}
                        onChange={(value) => onChange('layout', value)}
                    />

                    {data.content_mode === 'classic' ? (
                        <ClassicEditor
                            content={data.content}
                            featuredImage={featuredImage}
                            error={errors.content}
                            onImageUpload={upload}
                            onChange={(value) => onChange('content', value)}
                        />
                    ) : (
                        <PageBuilderPanel pageId={pageId} />
                    )}

                    <SeoFormSection
                        metaTitle={
                            data.meta_title
                        }
                        metaDescription={
                            data.meta_description
                        }
                        seo={
                            data.seo_meta
                        }
                        errors={{
                            meta_title:
                                errors.meta_title,

                            meta_description:
                                errors.meta_description,

                            canonical_url:
                                errors[
                                    'seo_meta.canonical_url'
                                ],

                            robots_index:
                                errors[
                                    'seo_meta.robots_index'
                                ],

                            robots_follow:
                                errors[
                                    'seo_meta.robots_follow'
                                ],

                            og_title:
                                errors[
                                    'seo_meta.og_title'
                                ],

                            og_description:
                                errors[
                                    'seo_meta.og_description'
                                ],

                            og_image:
                                errors[
                                    'seo_meta.og_image'
                                ],

                            twitter_title:
                                errors[
                                    'seo_meta.twitter_title'
                                ],

                            twitter_description:
                                errors[
                                    'seo_meta.twitter_description'
                                ],

                            twitter_image:
                                errors[
                                    'seo_meta.twitter_image'
                                ],
                        }}
                        onMetaTitleChange={(value) =>
                            onChange(
                                'meta_title',
                                value,
                            )
                        }
                        onMetaDescriptionChange={(value) =>
                            onChange(
                                'meta_description',
                                value,
                            )
                        }
                        onSeoChange={(key, value) =>
                            onChange(
                                'seo_meta',
                                {
                                    ...data.seo_meta,
                                    [key]: value,
                                },
                            )
                        }
                    />
                </div>

                <div className="space-y-6">
                    <section className={sectionClass}>
                        <h2 className="mb-5 text-lg font-semibold text-neutral-900 dark:text-neutral-100">
                            Publishing
                        </h2>

                        <div className="space-y-5">
                            <Field label="Page Type" error={errors.type}>
                                <select
                                    value={data.type}
                                    onChange={(event) =>
                                        onChange(
                                            'type',
                                            event.target.value as PageFormValues['type'],
                                        )
                                    }
                                    className={inputClass}
                                >
                                    {options.types.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field label="Status" error={errors.status}>
                                <select
                                    value={data.status}
                                    onChange={(event) =>
                                        onChange(
                                            'status',
                                            event.target.value as PageFormValues['status'],
                                        )
                                    }
                                    className={inputClass}
                                >
                                    {options.statuses.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field
                                label="Publish At"
                                hint="Optional. Leave blank when no publication date is required."
                                error={errors.published_at}
                            >
                                <input
                                    type="datetime-local"
                                    value={data.published_at}
                                    onChange={(event) =>
                                        onChange('published_at', event.target.value)
                                    }
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                    </section>

                    <PageDisplaySettings
                        showBreadcrumbs={data.show_breadcrumbs}
                        error={errors.show_breadcrumbs}
                        onShowBreadcrumbsChange={(value) => onChange('show_breadcrumbs', value)}
                    />

                    <section className={sectionClass}>
                        <h2 className="text-sm font-semibold text-neutral-900 dark:text-neutral-100">
                            Active Editor
                        </h2>

                        <p className="mt-2 text-sm text-neutral-500 dark:text-neutral-400">
                            {data.content_mode === 'classic'
                                ? 'Classic Editor is currently active for this page.'
                                : 'Page Builder is currently active for this page.'}
                        </p>
                    </section>

                    {editorError && <p role="alert" className="text-sm text-red-600">{editorError}</p>}
                    {uploadCount > 0 && <p role="status" className="text-sm text-neutral-500">Uploading page image...</p>}
                    <button
                        type="submit"
                        disabled={processing || uploadCount > 0 || (data.content_mode === 'classic' && !editorReady)}
                        className="w-full rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-neutral-700 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-neutral-100 dark:text-neutral-900 dark:hover:bg-neutral-300"
                    >
                        {processing ? 'Saving...' : submitLabel}
                    </button>
                </div>
            </div>
        </form>
    )
}

interface PageLayoutSelectorProps {
    value: PageLayout
    error?: string
    onChange: (value: PageLayout) => void
}

interface PageLayoutOption {
    value: PageLayout
    label: string
    description: string
}

const pageLayoutOptions: PageLayoutOption[] = [
    {
        value: 'full_width',
        label: 'Full Width',
        description: 'Display page content without a sidebar.',
    },
    {
        value: 'left_sidebar',
        label: 'Left Sidebar',
        description: 'Display a sidebar on the left and page content on the right.',
    },
    {
        value: 'right_sidebar',
        label: 'Right Sidebar',
        description: 'Display page content on the left and a sidebar on the right.',
    },
]

function PageLayoutSelector({ value, error, onChange }: PageLayoutSelectorProps) {
    return (
        <section className={sectionClass}>
            <div className="mb-5">
                <h2 className="text-lg font-semibold text-neutral-900 dark:text-neutral-100">
                    Page Layout
                </h2>

                <p className="mt-1 text-sm leading-6 text-neutral-500 dark:text-neutral-400">
                    Choose the overall content structure for this page. Sidebar content will be
                    configured separately.
                </p>
            </div>

            {error && <p className="mb-4 text-sm text-red-600">{error}</p>}

            <div role="radiogroup" aria-label="Page layout" className="grid gap-4 md:grid-cols-3">
                {pageLayoutOptions.map((option) => {
                    const selected = value === option.value

                    return (
                        <label
                            key={option.value}
                            className={[
                                'cursor-pointer rounded-xl border p-4 transition',
                                selected
                                    ? 'border-neutral-900 bg-neutral-50 ring-1 ring-neutral-900 dark:border-neutral-100 dark:bg-neutral-900 dark:ring-neutral-100'
                                    : 'border-neutral-200 bg-white hover:border-neutral-400 dark:border-neutral-800 dark:bg-neutral-950 dark:hover:border-neutral-600',
                            ].join(' ')}
                        >
                            <input
                                type="radio"
                                name="layout"
                                value={option.value}
                                checked={selected}
                                onChange={() => onChange(option.value)}
                                className="sr-only"
                            />

                            <PageLayoutDiagram layout={option.value} selected={selected} />

                            <span className="mt-4 block text-sm font-semibold text-neutral-900 dark:text-neutral-100">
                                {option.label}
                            </span>

                            <span className="mt-1 block text-xs leading-5 text-neutral-500 dark:text-neutral-400">
                                {option.description}
                            </span>
                        </label>
                    )
                })}
            </div>
        </section>
    )
}

function PageLayoutDiagram({ layout, selected }: { layout: PageLayout; selected: boolean }) {
    const sidebarClass = selected
        ? 'bg-neutral-700 dark:bg-neutral-300'
        : 'bg-neutral-300 dark:bg-neutral-700'

    const contentClass = selected
        ? 'bg-neutral-200 dark:bg-neutral-700'
        : 'bg-neutral-100 dark:bg-neutral-800'

    return (
        <span
            aria-hidden="true"
            className={[
                'flex h-20 overflow-hidden rounded-lg border p-2 transition',
                selected
                    ? 'border-neutral-400 bg-white dark:border-neutral-600 dark:bg-neutral-950'
                    : 'border-neutral-200 bg-neutral-50 dark:border-neutral-800 dark:bg-neutral-900',
            ].join(' ')}
        >
            {layout === 'left_sidebar' && (
                <span className={['mr-2 w-1/4 rounded', sidebarClass].join(' ')} />
            )}

            <span className={['min-w-0 flex-1 rounded', contentClass].join(' ')} />

            {layout === 'right_sidebar' && (
                <span className={['ml-2 w-1/4 rounded', sidebarClass].join(' ')} />
            )}
        </span>
    )
}

interface PageDisplaySettingsProps {
    showBreadcrumbs: boolean
    error?: string
    onShowBreadcrumbsChange: (value: boolean) => void
}

function PageDisplaySettings({
    showBreadcrumbs,
    error,
    onShowBreadcrumbsChange,
}: PageDisplaySettingsProps) {
    return (
        <section className={sectionClass}>
            <div className="mb-5">
                <h2 className="text-lg font-semibold text-neutral-900 dark:text-neutral-100">
                    Page Display
                </h2>

                <p className="mt-1 text-sm leading-6 text-neutral-500 dark:text-neutral-400">
                    Control optional storefront elements for this page.
                </p>
            </div>

            <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-neutral-200 p-4 dark:border-neutral-800">
                <input
                    type="checkbox"
                    checked={showBreadcrumbs}
                    onChange={(event) => onShowBreadcrumbsChange(event.target.checked)}
                    className="mt-0.5 h-4 w-4 rounded border-neutral-300"
                />

                <span>
                    <span className="block text-sm font-medium text-neutral-900 dark:text-neutral-100">
                        Show breadcrumbs
                    </span>

                    <span className="mt-1 block text-xs leading-5 text-neutral-500 dark:text-neutral-400">
                        Display the breadcrumb navigation above this page on the storefront.
                    </span>
                </span>
            </label>

            {error && <p className="mt-2 text-sm text-red-600">{error}</p>}
        </section>
    )
}

interface ClassicEditorProps {
    content: string
    featuredImage: string | null
    error?: string
    onChange: (value: string) => void
    onImageUpload: (file: File) => ReturnType<typeof uploadClassicPageImage>
}

function ClassicEditor({ content, featuredImage, error, onChange, onImageUpload }: ClassicEditorProps) {
    return (
        <section className={sectionClass}>
            <div className="mb-5">
                <h2 className="text-lg font-semibold text-neutral-900 dark:text-neutral-100">
                    Classic Editor
                </h2>

                <p className="mt-1 text-sm text-neutral-500 dark:text-neutral-400">
                    Write the main content for a traditional page.
                </p>
            </div>

            <div className="space-y-6">
                <Field
                    label="Content"
                    hint="Add formatted content, images, tables and videos. Return to Visual mode before saving HTML code changes."
                    error={error}
                >
                    <div className="mw-classic-page-editor mw-product-editor min-w-0" role="group" aria-label="Classic page content">
                        <LazyProductDescriptionEditor
                            value={content}
                            onChange={onChange}
                            minHeight={420}
                            imageUploadUrl={route('admin.pages.classic-media.store')}
                            onImageUpload={onImageUpload}
                        />
                    </div>
                </Field>

                <div>
                    <div className="mb-1.5 text-sm font-medium text-neutral-800 dark:text-neutral-200">
                        Featured Image
                    </div>

                    {featuredImage ? (
                        <div className="overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-800">
                            <img
                                src={featuredImage}
                                alt=""
                                className="max-h-72 w-full object-cover"
                            />
                        </div>
                    ) : (
                        <div className="flex min-h-36 items-center justify-center rounded-xl border border-dashed border-neutral-300 bg-neutral-50 p-6 text-center dark:border-neutral-700 dark:bg-neutral-900/50">
                            <div>
                                <p className="text-sm font-medium text-neutral-700 dark:text-neutral-200">
                                    No featured image
                                </p>

                                <p className="mt-1 text-xs leading-5 text-neutral-500 dark:text-neutral-400">
                                    Secure featured-image upload will be connected through the
                                    server-side media/storage workflow in a later builder step.
                                </p>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </section>
    )
}

interface PageBuilderPanelProps {
    pageId: number | null
}

function PageBuilderPanel({ pageId }: PageBuilderPanelProps) {
    return (
        <section className={sectionClass}>
            <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 className="text-lg font-semibold text-neutral-900 dark:text-neutral-100">
                        Page Builder
                    </h2>

                    <p className="mt-1 max-w-2xl text-sm leading-6 text-neutral-500 dark:text-neutral-400">
                        This page uses section-based content. Open the dedicated Page Builder to
                        add, edit, arrange, and remove sections.
                    </p>
                </div>

                {pageId !== null ? (
                    <Link
                        href={route('admin.pages.builder', pageId)}
                        className="inline-flex shrink-0 items-center justify-center rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-neutral-700 dark:bg-neutral-100 dark:text-neutral-900 dark:hover:bg-neutral-300"
                    >
                        Open Page Builder
                    </Link>
                ) : (
                    <span className="shrink-0 text-sm text-neutral-500 dark:text-neutral-400">
                        Save the page first
                    </span>
                )}
            </div>
        </section>
    )
}

interface FieldProps {
    label: string
    hint?: string
    error?: string
    children: ReactNode
}

function Field({ label, hint, error, children }: FieldProps) {
    return (
        <div>
            <label className="mb-1.5 block text-sm font-medium text-neutral-800 dark:text-neutral-200">
                {label}
            </label>

            {children}

            {hint && !error && (
                <p className="mt-1.5 text-xs text-neutral-500 dark:text-neutral-400">{hint}</p>
            )}

            {error && <p className="mt-1.5 text-sm text-red-600">{error}</p>}
        </div>
    )
}

const sectionClass =
    'rounded-xl border border-neutral-200 bg-white p-6 shadow-sm dark:border-neutral-800 dark:bg-neutral-950'

const inputClass =
    'w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 shadow-sm outline-none transition focus:border-neutral-500 focus:ring-2 focus:ring-neutral-200 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-100 dark:focus:border-neutral-500 dark:focus:ring-neutral-800'

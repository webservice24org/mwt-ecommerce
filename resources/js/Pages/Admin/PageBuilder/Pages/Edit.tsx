import { Link, useForm } from '@inertiajs/react'
import type { FormEvent } from 'react'

import AdminLayout from '@/Layouts/Admin/AdminLayout'
import type { PageData, PageFormOptions, PageFormValues } from '@/types/page-builder'

import PageForm from './Partials/PageForm'

interface Props {
    page: PageData
    options: PageFormOptions
}

export default function Edit({ page, options }: Props) {
    const form = useForm<PageFormValues>({
        type: page.type,
        layout: page.layout,
        show_breadcrumbs: page.show_breadcrumbs,
        title: page.title,
        slug: page.slug,
        status: page.status,
        content_mode: page.content_mode,
        content: page.content ?? '',
        meta_title: page.seo.meta_title ?? '',
        meta_description: page.seo.meta_description ?? '',
        seo_meta: {
            canonical_url:
                page.seo.canonical_url ?? '',

            robots_index:
                page.seo.robots_index ?? null,

            robots_follow:
                page.seo.robots_follow ?? null,

            og_title:
                page.seo.og_title ?? '',

            og_description:
                page.seo.og_description ?? '',

            og_image:
                page.seo.og_image ?? '',

            twitter_title:
                page.seo.twitter_title ?? '',

            twitter_description:
                page.seo.twitter_description ?? '',

            twitter_image:
                page.seo.twitter_image ?? '',
        },
        published_at: toDateTimeLocal(page.published_at),
    })

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault()

        form.put(route('admin.pages.update', page.id), {
            preserveScroll: true,
            onSuccess: (response) => {
                // The backend rewrites temporary managed image references on save.
                // Use its canonical content rather than resubmitting expired uploads.
                const saved = response.props.page as PageData | undefined
                if (saved?.id === page.id) {
                    const content = saved.content ?? ''
                    form.setData('content', content)
                }
            },
        })
    }

    return (
        <AdminLayout
            title={`Edit ${page.title}`}
            description="Edit page details, content, layout, publishing settings, and SEO."
            actions={
                <Link
                    href={route('admin.pages.index')}
                    className="inline-flex items-center rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-medium text-neutral-700 transition hover:bg-neutral-50 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-200 dark:hover:bg-neutral-800"
                >
                    Back to Pages
                </Link>
            }
        >
            <PageForm
                data={form.data}
                options={options}
                errors={form.errors}
                processing={form.processing}
                submitLabel="Save Changes"
                pageId={page.id}
                featuredImage={page.featured_image}
                onChange={form.setData}
                onSubmit={submit}
            />
        </AdminLayout>
    )
}

function toDateTimeLocal(value: string | null): string {
    if (!value) {
        return ''
    }

    const date = new Date(value)

    if (Number.isNaN(date.getTime())) {
        return ''
    }

    const offset = date.getTimezoneOffset() * 60_000

    return new Date(date.getTime() - offset).toISOString().slice(0, 16)
}

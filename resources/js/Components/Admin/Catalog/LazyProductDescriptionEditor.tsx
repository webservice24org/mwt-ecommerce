import { Component, useEffect, useState, type ReactNode } from 'react'
import type { TiptapEditorProps } from '@webservice24org/laravel-tiptap-editor'
import { createSharedProductEditorLoader } from './sharedProductEditorLoader'

const loadEditor = createSharedProductEditorLoader(() => import('./ProductDescriptionEditorRuntime'))
type Runtime = Awaited<ReturnType<typeof loadEditor>>
type LoadState = { status: 'loading' } | { status: 'failed' } | { status: 'loaded'; runtime: Runtime }

class EditorRenderBoundary extends Component<{ children: ReactNode; minHeight: number }, { failed: boolean }> {
    state = { failed: false }

    static getDerivedStateFromError() {
        return { failed: true }
    }

    render() {
        if (this.state.failed) {
            return (
                <div data-product-editor-state="failed" role="alert" style={{ minHeight: this.props.minHeight }}>
                    The description editor could not render. Do not save this form. Preserve your unsaved changes before reloading the page.
                </div>
            )
        }

        return this.props.children
    }
}

/** Module-load state is not a guarantee that the editor engine is initialized. */
export default function LazyProductDescriptionEditor(props: TiptapEditorProps) {
    const [attempt, setAttempt] = useState(0)
    const [state, setState] = useState<LoadState>({ status: 'loading' })
    const minHeight = typeof props.minHeight === 'number' ? props.minHeight : 160

    useEffect(() => {
        let active = true

        loadEditor().then(
            (runtime) => { if (active) setState({ status: 'loaded', runtime }) },
            () => { if (active) setState({ status: 'failed' }) },
        )

        return () => { active = false }
    }, [attempt])

    if (state.status === 'loading') {
        return (
            <div data-product-editor-state="loading" role="status" aria-busy="true" style={{ minHeight }}>
                Loading description editor...
            </div>
        )
    }

    if (state.status === 'failed') {
        return (
            <div data-product-editor-state="failed" role="alert" style={{ minHeight }}>
                <p>The description editor could not load. Do not save this form.</p>
                <button type="button" className="underline" onClick={() => {
                    setState({ status: 'loading' })
                    setAttempt((value) => value + 1)
                }}>Retry editor loading</button>
                <p>If retry fails, preserve your unsaved changes before reloading the page.</p>
            </div>
        )
    }

    const Editor = state.runtime.default

    return (
        <EditorRenderBoundary minHeight={minHeight}>
            <div data-product-editor-state="mounted">
                <Editor {...props} />
            </div>
        </EditorRenderBoundary>
    )
}

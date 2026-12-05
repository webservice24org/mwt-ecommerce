import { useLayoutEffect, useMemo, useRef } from 'react'
import type { ComponentPropsWithoutRef } from 'react'
import { installEditorImageDimensions, type EditorImageDimensionsMap } from './editor-image-dimensions'
import { prioritizeClassicImage } from './classic-image-priority'
import { installEditorImageCandidates } from './editor-image-candidates'
import type { EditorImageMap, EditorImageModule } from './editor-image-candidates'

interface Props extends Omit<ComponentPropsWithoutRef<'div'>, 'children' | 'dangerouslySetInnerHTML'> {
    html: string
    module: EditorImageModule
    owner: number
    candidates?: EditorImageMap
    prioritizeVisibleImage?: boolean
    imageDimensions?: EditorImageDimensionsMap
}

/** Uses the existing rich-text div; keeps figure > img and caption layout intact. */
export default function EditorResponsiveContent({ html, module, owner, candidates, imageDimensions, prioritizeVisibleImage = false, ...attributes }: Props) {
    const ref = useRef<HTMLDivElement>(null)
    // Preserve the exact sanitized input and do not reset the live DOM on unrelated renders.
    const content = useMemo(() => ({ __html: html }), [html])
    useLayoutEffect(() => {
        const container = ref.current
        if (!container) return
        const restoreDimensions = module === 'classic_page'
            ? installEditorImageDimensions(container, html, owner, imageDimensions)
            : () => {}
        const restoreCandidates = installEditorImageCandidates(container, html, module, owner, candidates)
        const restorePriority = prioritizeVisibleImage && module === 'classic_page'
            ? prioritizeClassicImage(container, html, owner)
            : () => {}
        return () => {
            restorePriority()
            restoreCandidates()
            restoreDimensions()
        }
    }, [html, module, owner, candidates, imageDimensions, prioritizeVisibleImage])

    return <div {...attributes} ref={ref} dangerouslySetInnerHTML={content} />
}

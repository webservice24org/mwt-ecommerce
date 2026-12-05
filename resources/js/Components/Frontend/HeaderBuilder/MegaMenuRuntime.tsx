import { builderStyleProps } from '@/lib/builderStyle'
import type { HeaderConfig } from '@/types/header-builder'
import { Link } from '@inertiajs/react'
import { ChevronDown } from 'lucide-react'
import type { StorefrontCategoryMenu } from '@/types/storefront'

export default function MegaMenu({
    id,
    config,
    categories,
}: {
    id: string
    config: HeaderConfig
    categories: StorefrontCategoryMenu
}) {
    if (!config.navigation.enabled || !config.mega_menu.enabled) {
        return null
    }

    const hasCatalogCategories = categories.length > 0

    return (
        <nav
            id={id}
            aria-label="Product categories"
            {...builderStyleProps(config.style, 'navigation')}
            className="hidden min-w-0 border-b border-neutral-800 bg-neutral-900 lg:block"
        >
            <div className="mx-auto grid w-full max-w-7xl min-w-0 grid-cols-12 gap-6 px-4 py-7 sm:px-6 lg:px-8 xl:gap-8">
                <div className="col-span-8 grid min-w-0 grid-cols-2 gap-x-6 gap-y-6 xl:grid-cols-3 xl:gap-x-8">
                    {hasCatalogCategories
                        ? categories.map((category) => (
                              <section key={category.id} className="min-w-0">
                                  <Link
                                      href={`/category/${encodeURIComponent(category.slug)}`}
                                      title={category.name}
                                      className="inline-flex max-w-full items-center gap-2 rounded-sm text-xs font-bold uppercase tracking-[0.08em] text-white transition hover:text-indigo-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                  >
                                      <span className="min-w-0 truncate">{category.name}</span>
                                      <ChevronDown
                                          className="-rotate-90 h-3 w-3 shrink-0 text-neutral-600"
                                          aria-hidden="true"
                                      />
                                  </Link>

                                  {category.children.length > 0 ? (
                                      <div className="mt-3 space-y-2.5">
                                          {category.children.map((child) => (
                                              <Link
                                                  key={child.id}
                                                  href={`/category/${encodeURIComponent(child.slug)}`}
                                                  title={child.name}
                                                  className="block truncate rounded-sm text-xs text-neutral-400 transition hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                              >
                                                  {child.name}
                                              </Link>
                                          ))}
                                      </div>
                                  ) : (
                                      <p className="mt-3 text-xs text-neutral-600">
                                          Browse products
                                      </p>
                                  )}
                              </section>
                          ))
                        : config.mega_menu.groups
                              .filter(
                                  (group) =>
                                      group.heading.trim() !== '' ||
                                      group.links.some((link) => link.label.trim() !== ''),
                              )
                              .map((group, groupIndex) => (
                                  <section
                                      key={`${group.heading}-${groupIndex}`}
                                      className="min-w-0"
                                  >
                                      {group.heading && (
                                          <h2
                                              title={group.heading}
                                              className="truncate text-xs font-bold uppercase tracking-[0.08em] text-white"
                                          >
                                              {group.heading}
                                          </h2>
                                      )}

                                      <div className="mt-3 space-y-2.5">
                                          {group.links
                                              .filter((link) => link.label.trim() !== '')
                                              .map((link, linkIndex) => (
                                                  <Link
                                                      key={`${link.label}-${linkIndex}`}
                                                      href={link.url || '#'}
                                                      title={link.label}
                                                      className="block truncate rounded-sm text-xs text-neutral-400 transition hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                                  >
                                                      {link.label}
                                                  </Link>
                                              ))}
                                      </div>
                                  </section>
                              ))}
                </div>

                {config.mega_menu.promotion.enabled && (
                    <div className="col-span-4 min-w-0">
                        <Link
                            href={config.mega_menu.promotion.url || '#'}
                            className="flex h-full min-h-44 min-w-0 flex-col justify-between overflow-hidden rounded-2xl border border-indigo-500/20 bg-gradient-to-br from-indigo-950 via-violet-950 to-neutral-950 p-5 transition hover:border-indigo-400/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            <div className="min-w-0">
                                {config.mega_menu.promotion.eyebrow && (
                                    <p className="truncate text-[10px] font-bold uppercase tracking-[0.12em] text-indigo-400">
                                        {config.mega_menu.promotion.eyebrow}
                                    </p>
                                )}

                                <p className="mt-2 line-clamp-4 max-w-xs break-words text-lg font-black leading-tight text-white">
                                    {config.mega_menu.promotion.title}
                                </p>
                            </div>

                            {config.mega_menu.promotion.button_label && (
                                <span className="mt-5 inline-flex min-h-9 max-w-full items-center rounded-lg bg-white px-3 text-xs font-bold text-neutral-950">
                                    <span className="truncate">
                                        {config.mega_menu.promotion.button_label}
                                    </span>
                                </span>
                            )}
                        </Link>
                    </div>
                )}
            </div>
        </nav>
    )
}

/**
 * MentionsDataView Component
 * 
 * Displays and manages article mentions using WordPress DataViews
 */

import { useState, useEffect } from '@wordpress/element';
import { Button, Modal, TextareaControl, SelectControl, Notice, Card, CardBody, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

// Import DataViews with fallback handling
let DataViews;
try {
    // Try the stable import first
    DataViews = require('@wordpress/dataviews/wp').DataViews;
} catch (error) {
    try {
        // Fallback to main package
        DataViews = require('@wordpress/dataviews').DataViews;
    } catch (error2) {
        console.warn('DataViews not available:', error, error2);
    }
}

const MentionsDataView = () => {
    const [mentions, setMentions] = useState([]);
    const [loading, setLoading] = useState(true);
    const [view, setView] = useState({
        type: 'table',
        perPage: 20,
        page: 1,
        search: '',
        filters: {},
        sort: { field: 'mention_date', direction: 'desc' }
    });
    const [paginationInfo, setPaginationInfo] = useState({
        totalItems: 0,
        totalPages: 1
    });
    const [editingMention, setEditingMention] = useState(null);
    const [notice, setNotice] = useState(null);

    // DataViews is imported from npm package

    // DataViews field configuration
    const fields = [
        {
            id: 'edition',
            label: __('Edition', 'gt-mention-tracker'),
            type: 'integer',
            enableSorting: true,
            render: ({ item }) => `#${item.edition}`
        },
        {
            id: 'mention_date',
            label: __('Date', 'gt-mention-tracker'),
            type: 'datetime',
            enableSorting: true,
            render: ({ item }) => new Date(item.mention_date).toLocaleDateString()
        },
        {
            id: 'article',
            label: __('Article', 'gt-mention-tracker'),
            enableGlobalSearch: true,
            render: ({ item }) => (
                <div className="gt-article-cell">
                    <a
                        href={item.article.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="gt-article-link"
                    >
                        {item.article.title}
                    </a>
                    {item.article.domain && (
                        <div className="gt-article-domain">
                            {item.article.domain}
                        </div>
                    )}
                </div>
            )
        },
        {
            id: 'author',
            label: __('Author', 'gt-mention-tracker'),
            enableGlobalSearch: true,
            render: ({ item }) => (
                <div className="gt-author-cell">
                    <strong>{item.author.name}</strong>
                    {item.author.social_handles && Object.keys(item.author.social_handles).length > 0 && (
                        <div className="gt-social-handles">
                            {Object.entries(item.author.social_handles).map(([platform, handle]) => 
                                handle && (
                                    <span
                                        key={platform}
                                        className={`gt-handle gt-handle-${platform}`}
                                        title={`${platform}: ${handle}`}
                                    >
                                        {getHandleIcon(platform)}
                                    </span>
                                )
                            )}
                        </div>
                    )}
                </div>
            )
        },
        {
            id: 'social_post_draft',
            label: __('Social Draft', 'gt-mention-tracker'),
            render: ({ item }) => (
                <div className="gt-social-draft-cell">
                    {item.social_post_draft ? (
                        <div>
                            <div
                                className="gt-draft-preview"
                                title={item.social_post_draft}
                            >
                                {truncateText(item.social_post_draft, 50)}
                            </div>
                            <span className={`gt-status gt-status-${item.social_post_status}`}>
                                {item.social_post_status}
                            </span>
                        </div>
                    ) : (
                        <span className="gt-no-draft">
                            {__('No draft', 'gt-mention-tracker')}
                        </span>
                    )}
                </div>
            )
        },
        {
            id: 'status',
            label: __('Status', 'gt-mention-tracker'),
            type: 'enumeration',
            elements: [
                { value: 'pending', label: __('Pending', 'gt-mention-tracker') },
                { value: 'needs_review', label: __('Needs Review', 'gt-mention-tracker') },
                { value: 'approved', label: __('Approved', 'gt-mention-tracker') }
            ],
            enableSorting: true,
            render: ({ item }) => (
                <span className={`gt-status gt-status-${item.status}`}>
                    {item.status.replace('_', ' ')}
                </span>
            )
        }
    ];

    // DataViews actions
    const actions = [
        {
            id: 'edit',
            label: __('Edit', 'gt-mention-tracker'),
            isPrimary: true,
            callback: (items) => {
                setEditingMention(items[0]);
            }
        },
        {
            id: 'approve',
            label: __('Approve', 'gt-mention-tracker'),
            supportsBulk: true,
            callback: async (items) => {
                await performBulkAction('approve', items.map(item => item.id));
            }
        },
        {
            id: 'generate_social_post',
            label: __('Generate Social Post', 'gt-mention-tracker'),
            supportsBulk: true,
            callback: async (items) => {
                await performBulkAction('generate_social_posts', items.map(item => item.id));
            }
        },
        {
            id: 'view_article',
            label: __('View Article', 'gt-mention-tracker'),
            callback: (items) => {
                window.open(items[0].article.url, '_blank');
            }
        },
        {
            id: 'delete',
            label: __('Delete', 'gt-mention-tracker'),
            isDestructive: true,
            supportsBulk: true,
            callback: async (items) => {
                if (confirm(__('Are you sure you want to delete the selected mentions?', 'gt-mention-tracker'))) {
                    await performBulkAction('delete', items.map(item => item.id));
                }
            }
        }
    ];

    // Load mentions data
    const loadMentions = async () => {
        setLoading(true);
        try {
            const params = new URLSearchParams({
                action: 'gt_get_mentions',
                nonce: gtAdminData.nonce,
                page: view.page,
                per_page: view.perPage,
                search: view.search,
                status: view.filters.status || '',
                edition: view.filters.edition || '',
                orderby: view.sort.field,
                order: view.sort.direction
            });

            const response = await fetch(`${gtAdminData.ajaxUrl}?${params}`);
            const result = await response.json();

            if (result.success) {
                setMentions(result.data.data);
                setPaginationInfo({
                    totalItems: result.data.total,
                    totalPages: result.data.total_pages
                });
            } else {
                setNotice({ type: 'error', message: __('Failed to load mentions', 'gt-mention-tracker') });
            }
        } catch (error) {
            setNotice({ type: 'error', message: __('Error loading mentions: ', 'gt-mention-tracker') + error.message });
        } finally {
            setLoading(false);
        }
    };

    // Perform bulk actions
    const performBulkAction = async (actionType, mentionIds) => {
        try {
            const response = await fetch(gtAdminData.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'gt_bulk_action',
                    nonce: gtAdminData.nonce,
                    action_type: actionType,
                    mention_ids: mentionIds
                })
            });

            const result = await response.json();

            if (result.success) {
                setNotice({ 
                    type: 'success', 
                    message: result.data.messages.join(', ') 
                });
                loadMentions(); // Reload data
            } else {
                setNotice({ type: 'error', message: result.data || __('Bulk action failed', 'gt-mention-tracker') });
            }
        } catch (error) {
            setNotice({ type: 'error', message: __('Error performing bulk action: ', 'gt-mention-tracker') + error.message });
        }
    };

    // Update mention
    const updateMention = async (mentionId, field, value) => {
        try {
            const response = await fetch(gtAdminData.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'gt_update_mention',
                    nonce: gtAdminData.nonce,
                    mention_id: mentionId,
                    field: field,
                    value: value
                })
            });

            const result = await response.json();

            if (result.success) {
                setNotice({ type: 'success', message: __('Updated successfully', 'gt-mention-tracker') });
                loadMentions();
                setEditingMention(null);
            } else {
                setNotice({ type: 'error', message: result.data || __('Update failed', 'gt-mention-tracker') });
            }
        } catch (error) {
            setNotice({ type: 'error', message: __('Error updating mention: ', 'gt-mention-tracker') + error.message });
        }
    };

    // Load data on mount and when view changes
    useEffect(() => {
        loadMentions();
    }, [view]);

    // Helper functions
    const getHandleIcon = (platform) => {
        const icons = {
            twitter: '🐦',
            bluesky: '🦋',
            linkedin: '💼',
            mastodon: '🐘'
        };
        return icons[platform] || '🔗';
    };

    const truncateText = (text, maxLength) => {
        if (!text || text.length <= maxLength) return text;
        return text.substring(0, maxLength) + '...';
    };

    // Check if DataViews loaded successfully
    if (!DataViews) {
        return (
            <div className="gt-mentions-dataview">
                <Card>
                    <CardBody>
                        <h3>{__('DataViews Not Available', 'gt-mention-tracker')}</h3>
                        <p>{__('DataViews component could not be loaded. Check console for details.', 'gt-mention-tracker')}</p>
                        {mentions.length === 0 ? (
                            <div>
                                <p>{__('No mentions found yet.', 'gt-mention-tracker')}</p>
                            </div>
                        ) : (
                            <p>{__('Found mentions but cannot display them.', 'gt-mention-tracker')}</p>
                        )}
                    </CardBody>
                </Card>
            </div>
        );
    }

    if (loading) {
        return (
            <div className="gt-mentions-dataview">
                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '40px' }}>
                    <Spinner />
                    <span style={{ marginLeft: '10px' }}>{__('Loading mentions...', 'gt-mention-tracker')}</span>
                </div>
            </div>
        );
    }

    return (
        <div className="gt-mentions-dataview">
            {notice && (
                <Notice
                    status={notice.type}
                    isDismissible={true}
                    onRemove={() => setNotice(null)}
                >
                    {notice.message}
                </Notice>
            )}

            <DataViews
                data={mentions}
                fields={fields}
                view={view}
                onChangeView={setView}
                actions={actions}
                paginationInfo={paginationInfo}
                defaultLayouts={{ table: {}, grid: {} }}
                supportedLayouts={['table', 'grid']}
                isLoading={loading}
            />

            {/* Edit Modal */}
            {editingMention && (
                <Modal
                    title={__('Edit Mention', 'gt-mention-tracker')}
                    onRequestClose={() => setEditingMention(null)}
                    className="gt-edit-mention-modal"
                >
                    <div className="gt-modal-content">
                        <h3>{editingMention.article.title}</h3>
                        <p>{__('By: ', 'gt-mention-tracker')}{editingMention.author.name}</p>
                        
                        <TextareaControl
                            label={__('Social Post Draft', 'gt-mention-tracker')}
                            value={editingMention.social_post_draft || ''}
                            onChange={(value) => setEditingMention({
                                ...editingMention,
                                social_post_draft: value
                            })}
                            rows={4}
                        />
                        
                        <SelectControl
                            label={__('Status', 'gt-mention-tracker')}
                            value={editingMention.status}
                            options={[
                                { label: __('Pending', 'gt-mention-tracker'), value: 'pending' },
                                { label: __('Needs Review', 'gt-mention-tracker'), value: 'needs_review' },
                                { label: __('Approved', 'gt-mention-tracker'), value: 'approved' }
                            ]}
                            onChange={(value) => setEditingMention({
                                ...editingMention,
                                status: value
                            })}
                        />
                        
                        <div className="gt-modal-actions">
                            <Button
                                variant="secondary"
                                onClick={() => setEditingMention(null)}
                            >
                                {__('Cancel', 'gt-mention-tracker')}
                            </Button>
                            <Button
                                variant="primary"
                                onClick={() => {
                                    updateMention(editingMention.id, 'social_post_draft', editingMention.social_post_draft);
                                    updateMention(editingMention.id, 'status', editingMention.status);
                                }}
                            >
                                {__('Save', 'gt-mention-tracker')}
                            </Button>
                        </div>
                    </div>
                </Modal>
            )}
        </div>
    );
};

export default MentionsDataView;
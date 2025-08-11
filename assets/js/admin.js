const { createElement, useState, useEffect } = wp.element;
const { DataViews } = wp.dataviews || {};
const { Button, Modal, TextareaControl, SelectControl, Notice } = wp.components;
const { __ } = wp.i18n;

// Mentions DataView Component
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

    // DataViews field configuration
    const fields = [
        {
            id: 'edition',
            label: 'Edition',
            type: 'integer',
            enableSorting: true,
            render: ({ item }) => `#${item.edition}`
        },
        {
            id: 'mention_date',
            label: 'Date',
            type: 'datetime',
            enableSorting: true,
            render: ({ item }) => new Date(item.mention_date).toLocaleDateString()
        },
        {
            id: 'article',
            label: 'Article',
            enableGlobalSearch: true,
            render: ({ item }) => 
                createElement('div', { className: 'gt-article-cell' },
                    createElement('a', {
                        href: item.article.url,
                        target: '_blank',
                        rel: 'noopener noreferrer',
                        className: 'gt-article-link'
                    }, item.article.title),
                    item.article.domain && createElement('div', {
                        className: 'gt-article-domain'
                    }, item.article.domain)
                )
        },
        {
            id: 'author',
            label: 'Author',
            enableGlobalSearch: true,
            render: ({ item }) => 
                createElement('div', { className: 'gt-author-cell' },
                    createElement('strong', null, item.author.name),
                    item.author.social_handles && Object.keys(item.author.social_handles).length > 0 &&
                    createElement('div', { className: 'gt-social-handles' },
                        Object.entries(item.author.social_handles).map(([platform, handle]) => 
                            handle && createElement('span', {
                                key: platform,
                                className: `gt-handle gt-handle-${platform}`,
                                title: `${platform}: ${handle}`
                            }, getHandleIcon(platform))
                        )
                    )
                )
        },
        {
            id: 'social_post_draft',
            label: 'Social Draft',
            render: ({ item }) => 
                createElement('div', { className: 'gt-social-draft-cell' },
                    item.social_post_draft ? 
                        createElement('div', null,
                            createElement('div', {
                                className: 'gt-draft-preview',
                                title: item.social_post_draft
                            }, truncateText(item.social_post_draft, 50)),
                            createElement('span', {
                                className: `gt-status gt-status-${item.social_post_status}`
                            }, item.social_post_status)
                        ) :
                        createElement('span', {
                            className: 'gt-no-draft'
                        }, 'No draft')
                )
        },
        {
            id: 'status',
            label: 'Status',
            type: 'enumeration',
            elements: [
                { value: 'pending', label: 'Pending' },
                { value: 'needs_review', label: 'Needs Review' },
                { value: 'approved', label: 'Approved' }
            ],
            enableSorting: true,
            render: ({ item }) => 
                createElement('span', {
                    className: `gt-status gt-status-${item.status}`
                }, item.status.replace('_', ' '))
        }
    ];

    // DataViews actions
    const actions = [
        {
            id: 'edit',
            label: 'Edit',
            isPrimary: true,
            callback: (items) => {
                setEditingMention(items[0]);
            }
        },
        {
            id: 'approve',
            label: 'Approve',
            supportsBulk: true,
            callback: async (items) => {
                await performBulkAction('approve', items.map(item => item.id));
            }
        },
        {
            id: 'generate_social_post',
            label: 'Generate Social Post',
            supportsBulk: true,
            callback: async (items) => {
                await performBulkAction('generate_social_posts', items.map(item => item.id));
            }
        },
        {
            id: 'view_article',
            label: 'View Article',
            callback: (items) => {
                window.open(items[0].article.url, '_blank');
            }
        },
        {
            id: 'delete',
            label: 'Delete',
            isDestructive: true,
            supportsBulk: true,
            callback: async (items) => {
                if (confirm('Are you sure you want to delete the selected mentions?')) {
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
                setNotice({ type: 'error', message: 'Failed to load mentions' });
            }
        } catch (error) {
            setNotice({ type: 'error', message: 'Error loading mentions: ' + error.message });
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
                setNotice({ type: 'error', message: result.data || 'Bulk action failed' });
            }
        } catch (error) {
            setNotice({ type: 'error', message: 'Error performing bulk action: ' + error.message });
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
                setNotice({ type: 'success', message: 'Updated successfully' });
                loadMentions();
                setEditingMention(null);
            } else {
                setNotice({ type: 'error', message: result.data || 'Update failed' });
            }
        } catch (error) {
            setNotice({ type: 'error', message: 'Error updating mention: ' + error.message });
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

    if (!DataViews) {
        return createElement('div', { className: 'notice notice-error' },
            createElement('p', null, 'DataViews component not available. Please ensure WordPress DataViews is installed.')
        );
    }

    return createElement('div', { className: 'gt-mentions-dataview' },
        notice && createElement(Notice, {
            status: notice.type,
            isDismissible: true,
            onRemove: () => setNotice(null)
        }, notice.message),

        createElement(DataViews, {
            data: mentions,
            fields: fields,
            view: view,
            onChangeView: setView,
            actions: actions,
            paginationInfo: paginationInfo,
            defaultLayouts: { table: {}, grid: {} },
            supportedLayouts: ['table', 'grid'],
            isLoading: loading
        }),

        // Edit Modal
        editingMention && createElement(Modal, {
            title: 'Edit Mention',
            onRequestClose: () => setEditingMention(null),
            className: 'gt-edit-mention-modal'
        },
            createElement('div', { className: 'gt-modal-content' },
                createElement('h3', null, editingMention.article.title),
                createElement('p', null, `By: ${editingMention.author.name}`),
                
                createElement(TextareaControl, {
                    label: 'Social Post Draft',
                    value: editingMention.social_post_draft || '',
                    onChange: (value) => setEditingMention({
                        ...editingMention,
                        social_post_draft: value
                    }),
                    rows: 4
                }),
                
                createElement(SelectControl, {
                    label: 'Status',
                    value: editingMention.status,
                    options: [
                        { label: 'Pending', value: 'pending' },
                        { label: 'Needs Review', value: 'needs_review' },
                        { label: 'Approved', value: 'approved' }
                    ],
                    onChange: (value) => setEditingMention({
                        ...editingMention,
                        status: value
                    })
                }),
                
                createElement('div', { className: 'gt-modal-actions' },
                    createElement(Button, {
                        variant: 'secondary',
                        onClick: () => setEditingMention(null)
                    }, 'Cancel'),
                    createElement(Button, {
                        variant: 'primary',
                        onClick: () => {
                            updateMention(editingMention.id, 'social_post_draft', editingMention.social_post_draft);
                            updateMention(editingMention.id, 'status', editingMention.status);
                        }
                    }, 'Save')
                )
            )
        )
    );
};

// Authors DataView Component
const AuthorsDataView = () => {
    const [authors, setAuthors] = useState([]);
    const [loading, setLoading] = useState(true);
    const [view, setView] = useState({
        type: 'table',
        perPage: 20,
        page: 1,
        search: '',
        filters: {},
        sort: { field: 'total_mentions', direction: 'desc' }
    });
    const [paginationInfo, setPaginationInfo] = useState({
        totalItems: 0,
        totalPages: 1
    });

    // DataViews field configuration for authors
    const fields = [
        {
            id: 'name',
            label: 'Author',
            enableSorting: true,
            enableGlobalSearch: true,
            render: ({ item }) => 
                createElement('div', { className: 'gt-author-name' },
                    createElement('strong', null, item.name),
                    item.website && createElement('div', null,
                        createElement('a', {
                            href: item.website,
                            target: '_blank',
                            rel: 'noopener noreferrer',
                            className: 'gt-author-website'
                        }, new URL(item.website).hostname)
                    )
                )
        },
        {
            id: 'social_handles',
            label: 'Social Handles',
            render: ({ item }) => 
                createElement('div', { className: 'gt-social-handles' },
                    Object.entries(item.social_handles || {}).map(([platform, handle]) => 
                        handle && createElement('span', {
                            key: platform,
                            className: `gt-handle gt-handle-${platform}`,
                            title: `${platform}: ${handle}`
                        }, `${getHandleIcon(platform)} ${handle}`)
                    )
                )
        },
        {
            id: 'total_mentions',
            label: 'Mentions',
            type: 'integer',
            enableSorting: true,
            render: ({ item }) => createElement('strong', null, item.total_mentions)
        },
        {
            id: 'handle_status',
            label: 'Status',
            type: 'enumeration',
            elements: [
                { value: 'complete', label: 'Complete' },
                { value: 'partial', label: 'Partial' },
                { value: 'missing', label: 'Missing' },
                { value: 'verified', label: 'Verified' }
            ],
            enableSorting: true,
            render: ({ item }) => 
                createElement('span', {
                    className: `gt-handle-status gt-status-${item.handle_status}`
                }, item.handle_status)
        },
        {
            id: 'first_mentioned',
            label: 'First Seen',
            type: 'datetime',
            enableSorting: true,
            render: ({ item }) => new Date(item.first_mentioned).toLocaleDateString()
        }
    ];

    // Helper function (same as in MentionsDataView)
    const getHandleIcon = (platform) => {
        const icons = {
            twitter: '🐦',
            bluesky: '🦋',
            linkedin: '💼',
            mastodon: '🐘'
        };
        return icons[platform] || '🔗';
    };

    // Load authors data
    const loadAuthors = async () => {
        setLoading(true);
        try {
            const params = new URLSearchParams({
                action: 'gt_get_authors',
                nonce: gtAdminData.nonce,
                page: view.page,
                per_page: view.perPage,
                search: view.search,
                handle_status: view.filters.handle_status || ''
            });

            const response = await fetch(`${gtAdminData.ajaxUrl}?${params}`);
            const result = await response.json();

            if (result.success) {
                setAuthors(result.data.data);
                setPaginationInfo({
                    totalItems: result.data.total,
                    totalPages: result.data.total_pages
                });
            }
        } catch (error) {
            console.error('Error loading authors:', error);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        loadAuthors();
    }, [view]);

    if (!DataViews) {
        return createElement('div', { className: 'notice notice-error' },
            createElement('p', null, 'DataViews component not available.')
        );
    }

    return createElement(DataViews, {
        data: authors,
        fields: fields,
        view: view,
        onChangeView: setView,
        paginationInfo: paginationInfo,
        defaultLayouts: { table: {}, grid: {} },
        supportedLayouts: ['table', 'grid'],
        isLoading: loading
    });
};

// Settings Page Component
const SettingsPage = () => {
    const [settings, setSettings] = useState({
        gt_openai_api_key: '',
        gt_twitter_api_key: '',
        gt_twitter_api_secret: '',
        gt_twitter_access_token: '',
        gt_twitter_access_token_secret: '',
        gt_twitter_bearer_token: '',
        gt_auto_process_newsletters: true,
        gt_auto_generate_social_posts: true,
        gt_default_social_delay: 30
    });
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState(null);
    const [testingConnection, setTestingConnection] = useState(false);
    const [connectionStatus, setConnectionStatus] = useState(null);

    const { TextControl, TextareaControl, ToggleControl, RangeControl, Card, CardHeader, CardBody, Flex, FlexItem } = wp.components;

    // Load settings on mount
    useEffect(() => {
        loadSettings();
    }, []);

    const loadSettings = async () => {
        setLoading(true);
        try {
            const response = await fetch(`${gtAdminData.ajaxUrl}?action=gt_get_settings&nonce=${gtAdminData.nonce}`);
            const result = await response.json();
            
            if (result.success) {
                setSettings(prevSettings => ({ ...prevSettings, ...result.data }));
            }
        } catch (error) {
            setNotice({ type: 'error', message: 'Failed to load settings' });
        } finally {
            setLoading(false);
        }
    };

    const saveSettings = async () => {
        setSaving(true);
        try {
            const response = await fetch(gtAdminData.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'gt_save_settings',
                    nonce: gtAdminData.nonce,
                    settings: JSON.stringify(settings)
                })
            });

            const result = await response.json();
            
            if (result.success) {
                setNotice({ type: 'success', message: 'Settings saved successfully!' });
            } else {
                setNotice({ type: 'error', message: result.data || 'Failed to save settings' });
            }
        } catch (error) {
            setNotice({ type: 'error', message: 'Error saving settings: ' + error.message });
        } finally {
            setSaving(false);
        }
    };

    const testTwitterConnection = async () => {
        setTestingConnection(true);
        setConnectionStatus(null);
        
        try {
            const response = await fetch(gtAdminData.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'gt_test_twitter_connection',
                    nonce: gtAdminData.nonce
                })
            });

            const result = await response.json();
            
            if (result.success) {
                setConnectionStatus({ 
                    type: 'success', 
                    message: 'Twitter connection successful!',
                    user: result.data.user
                });
            } else {
                setConnectionStatus({ 
                    type: 'error', 
                    message: result.data || 'Connection failed' 
                });
            }
        } catch (error) {
            setConnectionStatus({ 
                type: 'error', 
                message: 'Error testing connection: ' + error.message 
            });
        } finally {
            setTestingConnection(false);
        }
    };

    const handleSettingChange = (key, value) => {
        setSettings(prev => ({ ...prev, [key]: value }));
    };

    if (loading) {
        return createElement('div', { className: 'gt-loading' }, 'Loading settings...');
    }

    return createElement('div', { className: 'gt-settings-page' },
        createElement('div', { className: 'wrap' },
            createElement('h1', null, 'GT Mention Tracker Settings'),
            
            notice && createElement(Notice, {
                status: notice.type,
                isDismissible: true,
                onRemove: () => setNotice(null)
            }, notice.message),

            // OpenAI Settings
            createElement(Card, null,
                createElement(CardHeader, null,
                    createElement('h2', null, 'OpenAI API Configuration')
                ),
                createElement(CardBody, null,
                    createElement('p', null, 'Configure OpenAI API for content parsing and social post generation.'),
                    createElement(TextControl, {
                        label: 'OpenAI API Key',
                        type: 'password',
                        value: settings.gt_openai_api_key,
                        onChange: (value) => handleSettingChange('gt_openai_api_key', value),
                        help: 'Get your API key from https://platform.openai.com/api-keys'
                    })
                )
            ),

            // Twitter API Settings  
            createElement(Card, null,
                createElement(CardHeader, null,
                    createElement('h2', null, 'Twitter API Configuration')
                ),
                createElement(CardBody, null,
                    createElement('p', null, 'Configure Twitter API credentials for social media posting.'),
                    
                    createElement(TextControl, {
                        label: 'API Key (Consumer Key)',
                        type: 'password',
                        value: settings.gt_twitter_api_key,
                        onChange: (value) => handleSettingChange('gt_twitter_api_key', value)
                    }),
                    
                    createElement(TextControl, {
                        label: 'API Secret (Consumer Secret)',
                        type: 'password',
                        value: settings.gt_twitter_api_secret,
                        onChange: (value) => handleSettingChange('gt_twitter_api_secret', value)
                    }),
                    
                    createElement(TextControl, {
                        label: 'Access Token',
                        type: 'password',
                        value: settings.gt_twitter_access_token,
                        onChange: (value) => handleSettingChange('gt_twitter_access_token', value)
                    }),
                    
                    createElement(TextControl, {
                        label: 'Access Token Secret',
                        type: 'password',
                        value: settings.gt_twitter_access_token_secret,
                        onChange: (value) => handleSettingChange('gt_twitter_access_token_secret', value)
                    }),
                    
                    createElement(TextControl, {
                        label: 'Bearer Token (Optional)',
                        type: 'password',
                        value: settings.gt_twitter_bearer_token,
                        onChange: (value) => handleSettingChange('gt_twitter_bearer_token', value),
                        help: 'Used for rate limit monitoring'
                    }),
                    
                    createElement('div', { style: { marginTop: '20px' } },
                        createElement(Button, {
                            variant: 'secondary',
                            onClick: testTwitterConnection,
                            isBusy: testingConnection,
                            disabled: !settings.gt_twitter_api_key || !settings.gt_twitter_api_secret
                        }, testingConnection ? 'Testing...' : 'Test Connection')
                    ),
                    
                    connectionStatus && createElement('div', { 
                        className: `gt-connection-status ${connectionStatus.type}`,
                        style: { marginTop: '10px', padding: '10px', border: '1px solid #ccc', borderRadius: '4px' }
                    },
                        createElement('strong', null, connectionStatus.type === 'success' ? '✅ ' : '❌ '),
                        connectionStatus.message,
                        connectionStatus.user && createElement('div', { style: { marginTop: '5px', fontSize: '0.9em' } },
                            `Connected as: ${connectionStatus.user.name || connectionStatus.user.username}`
                        )
                    )
                )
            ),

            // Automation Settings
            createElement(Card, null,
                createElement(CardHeader, null,
                    createElement('h2', null, 'Automation Settings')
                ),
                createElement(CardBody, null,
                    createElement(ToggleControl, {
                        label: 'Auto-process newsletters',
                        checked: settings.gt_auto_process_newsletters,
                        onChange: (value) => handleSettingChange('gt_auto_process_newsletters', value),
                        help: 'Automatically parse newsletter content when published'
                    }),
                    
                    createElement(ToggleControl, {
                        label: 'Auto-generate social posts',
                        checked: settings.gt_auto_generate_social_posts,
                        onChange: (value) => handleSettingChange('gt_auto_generate_social_posts', value),
                        help: 'Automatically generate social media drafts for approved mentions'
                    }),
                    
                    createElement(RangeControl, {
                        label: 'Default social post delay (minutes)',
                        value: settings.gt_default_social_delay,
                        onChange: (value) => handleSettingChange('gt_default_social_delay', value),
                        min: 5,
                        max: 120,
                        help: 'Time between scheduled social media posts'
                    })
                )
            ),

            // Twitter Setup Instructions
            createElement(Card, null,
                createElement(CardHeader, null,
                    createElement('h2', null, 'Twitter Setup Instructions')
                ),
                createElement(CardBody, null,
                    createElement('ol', null,
                        createElement('li', null, 'Go to ', 
                            createElement('a', { 
                                href: 'https://developer.twitter.com/', 
                                target: '_blank',
                                rel: 'noopener noreferrer'
                            }, 'developer.twitter.com'),
                            ' and create a new app'
                        ),
                        createElement('li', null, 'Generate API Keys and Access Tokens'),
                        createElement('li', null, 'Copy the credentials to the fields above'),
                        createElement('li', null, 'Ensure your app has "Read and Write" permissions'),
                        createElement('li', null, 'Test the connection using the button above')
                    ),
                    createElement('div', { style: { marginTop: '15px', padding: '10px', backgroundColor: '#f0f6fc', border: '1px solid #d1ecf1', borderRadius: '4px' } },
                        createElement('strong', null, 'Rate Limits:'),
                        createElement('ul', { style: { marginTop: '5px' } },
                            createElement('li', null, 'Tweet creation: 300 per 15 minutes'),
                            createElement('li', null, 'Tweet deletion: 300 per 15 minutes'),
                            createElement('li', null, 'Media upload: 300 per 15 minutes')
                        )
                    )
                )
            ),

            // Save Button
            createElement('div', { style: { marginTop: '30px' } },
                createElement(Button, {
                    variant: 'primary',
                    onClick: saveSettings,
                    isBusy: saving,
                    style: { marginRight: '10px' }
                }, saving ? 'Saving...' : 'Save Settings'),
                
                createElement(Button, {
                    variant: 'secondary',
                    onClick: loadSettings
                }, 'Reset')
            )
        )
    );
};

// Import Page Component
const ImportPage = () => {
    const [importStatus, setImportStatus] = useState('idle');
    const [importResults, setImportResults] = useState(null);
    const [importSettings, setImportSettings] = useState({
        dateStart: '2018-01-01',
        dateEnd: new Date().toISOString().split('T')[0],
        batchSize: 5,
        specificPostIds: ''
    });
    const [notice, setNotice] = useState(null);

    const { TextControl, RangeControl, Card, CardHeader, CardBody } = wp.components;

    const startImport = async () => {
        setImportStatus('processing');
        setImportResults(null);
        setNotice(null);

        try {
            const response = await fetch(gtAdminData.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'gt_import_historical',
                    nonce: gtAdminData.nonce,
                    settings: JSON.stringify(importSettings)
                })
            });

            const result = await response.json();
            
            if (result.success) {
                setImportResults(result.data);
                
                if (result.data.status === 'complete') {
                    setImportStatus('completed');
                    setNotice({ 
                        type: 'success', 
                        message: `Import completed! Processed ${result.data.processed} newsletters, found ${result.data.mentions_found} mentions.` 
                    });
                } else if (result.data.status === 'more_batches') {
                    setNotice({ 
                        type: 'info', 
                        message: `Batch completed. ${result.data.remaining} newsletters remaining. Continue import?` 
                    });
                    setImportStatus('paused');
                }
            } else {
                setImportStatus('error');
                setNotice({ type: 'error', message: result.data || 'Import failed' });
            }
        } catch (error) {
            setImportStatus('error');
            setNotice({ type: 'error', message: 'Import error: ' + error.message });
        }
    };

    const continueImport = () => {
        startImport();
    };

    const handleSettingChange = (key, value) => {
        setImportSettings(prev => ({ ...prev, [key]: value }));
    };

    return createElement('div', { className: 'gt-import-page' },
        createElement('div', { className: 'wrap' },
            createElement('h1', null, 'Import Historical Newsletters'),
            
            notice && createElement(Notice, {
                status: notice.type,
                isDismissible: true,
                onRemove: () => setNotice(null)
            }, notice.message),

            createElement(Card, null,
                createElement(CardHeader, null,
                    createElement('h2', null, 'Import Settings')
                ),
                createElement(CardBody, null,
                    createElement('p', null, 'Import and process historical newsletter posts to extract article mentions.'),
                    
                    createElement(TextControl, {
                        label: 'Start Date',
                        type: 'date',
                        value: importSettings.dateStart,
                        onChange: (value) => handleSettingChange('dateStart', value),
                        help: 'Import newsletters from this date onwards'
                    }),
                    
                    createElement(TextControl, {
                        label: 'End Date',
                        type: 'date',
                        value: importSettings.dateEnd,
                        onChange: (value) => handleSettingChange('dateEnd', value),
                        help: 'Import newsletters up to this date'
                    }),
                    
                    createElement(RangeControl, {
                        label: 'Batch Size',
                        value: importSettings.batchSize,
                        onChange: (value) => handleSettingChange('batchSize', value),
                        min: 1,
                        max: 20,
                        help: 'Number of newsletters to process per batch (lower = safer for large imports)'
                    }),
                    
                    createElement(TextareaControl, {
                        label: 'Specific Post IDs (Optional)',
                        value: importSettings.specificPostIds,
                        onChange: (value) => handleSettingChange('specificPostIds', value),
                        help: 'Comma-separated list of specific post IDs to import (leave empty to import by date range)',
                        rows: 3
                    })
                )
            ),

            importResults && createElement(Card, null,
                createElement(CardHeader, null,
                    createElement('h2', null, 'Import Results')
                ),
                createElement(CardBody, null,
                    createElement('div', { className: 'gt-import-stats' },
                        createElement('p', null, `Status: ${importResults.status}`),
                        createElement('p', null, `Newsletters processed: ${importResults.processed}`),
                        createElement('p', null, `Mentions found: ${importResults.mentions_found}`),
                        
                        importResults.errors && importResults.errors.length > 0 && 
                        createElement('div', null,
                            createElement('h4', null, 'Errors:'),
                            createElement('ul', null,
                                importResults.errors.map((error, index) => 
                                    createElement('li', { key: index }, 
                                        `${error.title}: ${error.error}`
                                    )
                                )
                            )
                        ),
                        
                        importResults.remaining > 0 && 
                        createElement('p', null, `Remaining newsletters: ${importResults.remaining}`)
                    )
                )
            ),

            createElement('div', { style: { marginTop: '20px' } },
                importStatus === 'idle' && 
                createElement(Button, {
                    variant: 'primary',
                    onClick: startImport
                }, 'Start Import'),
                
                importStatus === 'processing' &&
                createElement(Button, {
                    variant: 'primary',
                    disabled: true
                }, 'Processing...'),
                
                importStatus === 'paused' &&
                createElement(Button, {
                    variant: 'primary',
                    onClick: continueImport
                }, 'Continue Import'),
                
                (importStatus === 'completed' || importStatus === 'error') &&
                createElement(Button, {
                    variant: 'secondary',
                    onClick: () => {
                        setImportStatus('idle');
                        setImportResults(null);
                        setNotice(null);
                    }
                }, 'Reset')
            ),

            createElement('div', { style: { marginTop: '20px', padding: '15px', backgroundColor: '#fff3cd', border: '1px solid #ffeaa7', borderRadius: '4px' } },
                createElement('h3', null, '⚠️ Important Notes:'),
                createElement('ul', null,
                    createElement('li', null, 'This process uses OpenAI API and will consume tokens'),
                    createElement('li', null, 'Large imports may take considerable time'),
                    createElement('li', null, 'Use smaller batch sizes for better reliability'),
                    createElement('li', null, 'The process can be safely interrupted and resumed'),
                    createElement('li', null, 'Duplicate mentions will be automatically detected and skipped')
                )
            )
        )
    );
};

// Initialize DataViews when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    // Mentions DataView
    const mentionsContainer = document.getElementById('gt-mentions-dataview');
    if (mentionsContainer && wp.element) {
        const { render } = wp.element;
        render(createElement(MentionsDataView), mentionsContainer);
    }

    // Authors DataView
    const authorsContainer = document.getElementById('gt-authors-dataview');
    if (authorsContainer && wp.element) {
        const { render } = wp.element;
        render(createElement(AuthorsDataView), authorsContainer);
    }

    // Settings Page
    const settingsContainer = document.getElementById('gt-settings-app');
    if (settingsContainer && wp.element) {
        const { render } = wp.element;
        render(createElement(SettingsPage), settingsContainer);
    }

    // Import Page
    const importContainer = document.getElementById('gt-import-app');
    if (importContainer && wp.element) {
        const { render } = wp.element;
        render(createElement(ImportPage), importContainer);
    }
});
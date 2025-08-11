/**
 * AuthorsDataView Component
 * 
 * Displays and manages author profiles using WordPress DataViews
 */

import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Card, CardBody, Spinner } from '@wordpress/components';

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

    // DataViews is imported from npm package

    // DataViews field configuration for authors
    const fields = [
        {
            id: 'name',
            label: __('Author', 'gt-mention-tracker'),
            enableSorting: true,
            enableGlobalSearch: true,
            render: ({ item }) => (
                <div className="gt-author-name">
                    <strong>{item.name}</strong>
                    {item.website && (
                        <div>
                            <a
                                href={item.website}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="gt-author-website"
                            >
                                {new URL(item.website).hostname}
                            </a>
                        </div>
                    )}
                </div>
            )
        },
        {
            id: 'social_handles',
            label: __('Social Handles', 'gt-mention-tracker'),
            render: ({ item }) => (
                <div className="gt-social-handles">
                    {Object.entries(item.social_handles || {}).map(([platform, handle]) => 
                        handle && (
                            <span
                                key={platform}
                                className={`gt-handle gt-handle-${platform}`}
                                title={`${platform}: ${handle}`}
                            >
                                {getHandleIcon(platform)} {handle}
                            </span>
                        )
                    )}
                </div>
            )
        },
        {
            id: 'total_mentions',
            label: __('Mentions', 'gt-mention-tracker'),
            type: 'integer',
            enableSorting: true,
            render: ({ item }) => <strong>{item.total_mentions}</strong>
        },
        {
            id: 'handle_status',
            label: __('Status', 'gt-mention-tracker'),
            type: 'enumeration',
            elements: [
                { value: 'complete', label: __('Complete', 'gt-mention-tracker') },
                { value: 'partial', label: __('Partial', 'gt-mention-tracker') },
                { value: 'missing', label: __('Missing', 'gt-mention-tracker') },
                { value: 'verified', label: __('Verified', 'gt-mention-tracker') }
            ],
            enableSorting: true,
            render: ({ item }) => (
                <span className={`gt-handle-status gt-status-${item.handle_status}`}>
                    {item.handle_status}
                </span>
            )
        },
        {
            id: 'first_mentioned',
            label: __('First Seen', 'gt-mention-tracker'),
            type: 'datetime',
            enableSorting: true,
            render: ({ item }) => new Date(item.first_mentioned).toLocaleDateString()
        }
    ];

    // Helper function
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

    // Check if DataViews loaded successfully
    if (!DataViews) {
        return (
            <div className="gt-authors-dataview">
                <Card>
                    <CardBody>
                        <h3>{__('DataViews Not Available', 'gt-mention-tracker')}</h3>
                        <p>{__('DataViews component could not be loaded.', 'gt-mention-tracker')}</p>
                    </CardBody>
                </Card>
            </div>
        );
    }

    if (loading) {
        return (
            <div className="gt-authors-dataview">
                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '40px' }}>
                    <Spinner />
                    <span style={{ marginLeft: '10px' }}>{__('Loading authors...', 'gt-mention-tracker')}</span>
                </div>
            </div>
        );
    }

    return (
        <div className="gt-authors-dataview">
            <DataViews
                data={authors}
                fields={fields}
                view={view}
                onChangeView={setView}
                paginationInfo={paginationInfo}
                defaultLayouts={{ table: {}, grid: {} }}
                supportedLayouts={['table', 'grid']}
                isLoading={loading}
            />
        </div>
    );
};

export default AuthorsDataView;
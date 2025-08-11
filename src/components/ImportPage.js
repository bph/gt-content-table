/**
 * ImportPage Component
 * 
 * Historical newsletter import functionality
 */

import { useState } from '@wordpress/element';
import { 
    TextControl, 
    TextareaControl, 
    RangeControl, 
    Card, 
    CardHeader, 
    CardBody, 
    Button,
    Notice 
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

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
                        message: __('Import completed! Processed ', 'gt-mention-tracker') + 
                               result.data.processed + 
                               __(' newsletters, found ', 'gt-mention-tracker') + 
                               result.data.mentions_found + 
                               __(' mentions.', 'gt-mention-tracker')
                    });
                } else if (result.data.status === 'more_batches') {
                    setNotice({ 
                        type: 'info', 
                        message: __('Batch completed. ', 'gt-mention-tracker') + 
                               result.data.remaining + 
                               __(' newsletters remaining. Continue import?', 'gt-mention-tracker')
                    });
                    setImportStatus('paused');
                }
            } else {
                setImportStatus('error');
                setNotice({ type: 'error', message: result.data || __('Import failed', 'gt-mention-tracker') });
            }
        } catch (error) {
            setImportStatus('error');
            setNotice({ type: 'error', message: __('Import error: ', 'gt-mention-tracker') + error.message });
        }
    };

    const continueImport = () => {
        startImport();
    };

    const handleSettingChange = (key, value) => {
        setImportSettings(prev => ({ ...prev, [key]: value }));
    };

    const resetImport = () => {
        setImportStatus('idle');
        setImportResults(null);
        setNotice(null);
    };

    return (
        <div className="gt-import-page">
            <div className="wrap">
                <h1>{__('Import Historical Newsletters', 'gt-mention-tracker')}</h1>
                
                {notice && (
                    <Notice
                        status={notice.type}
                        isDismissible={true}
                        onRemove={() => setNotice(null)}
                    >
                        {notice.message}
                    </Notice>
                )}

                <Card>
                    <CardHeader>
                        <h2>{__('Import Settings', 'gt-mention-tracker')}</h2>
                    </CardHeader>
                    <CardBody>
                        <p>{__('Import and process historical newsletter posts to extract article mentions.', 'gt-mention-tracker')}</p>
                        
                        <TextControl
                            label={__('Start Date', 'gt-mention-tracker')}
                            type="date"
                            value={importSettings.dateStart}
                            onChange={(value) => handleSettingChange('dateStart', value)}
                            help={__('Import newsletters from this date onwards', 'gt-mention-tracker')}
                        />
                        
                        <TextControl
                            label={__('End Date', 'gt-mention-tracker')}
                            type="date"
                            value={importSettings.dateEnd}
                            onChange={(value) => handleSettingChange('dateEnd', value)}
                            help={__('Import newsletters up to this date', 'gt-mention-tracker')}
                        />
                        
                        <RangeControl
                            label={__('Batch Size', 'gt-mention-tracker')}
                            value={importSettings.batchSize}
                            onChange={(value) => handleSettingChange('batchSize', value)}
                            min={1}
                            max={20}
                            help={__('Number of newsletters to process per batch (lower = safer for large imports)', 'gt-mention-tracker')}
                        />
                        
                        <TextareaControl
                            label={__('Specific Post IDs (Optional)', 'gt-mention-tracker')}
                            value={importSettings.specificPostIds}
                            onChange={(value) => handleSettingChange('specificPostIds', value)}
                            help={__('Comma-separated list of specific post IDs to import (leave empty to import by date range)', 'gt-mention-tracker')}
                            rows={3}
                        />
                    </CardBody>
                </Card>

                {importResults && (
                    <Card>
                        <CardHeader>
                            <h2>{__('Import Results', 'gt-mention-tracker')}</h2>
                        </CardHeader>
                        <CardBody>
                            <div className="gt-import-stats">
                                <p>{__('Status: ', 'gt-mention-tracker')}{importResults.status}</p>
                                <p>{__('Newsletters processed: ', 'gt-mention-tracker')}{importResults.processed}</p>
                                <p>{__('Mentions found: ', 'gt-mention-tracker')}{importResults.mentions_found}</p>
                                
                                {importResults.errors && importResults.errors.length > 0 && (
                                    <div>
                                        <h4>{__('Errors:', 'gt-mention-tracker')}</h4>
                                        <ul>
                                            {importResults.errors.map((error, index) => (
                                                <li key={index}>
                                                    {error.title}: {error.error}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                                
                                {importResults.remaining > 0 && (
                                    <p>{__('Remaining newsletters: ', 'gt-mention-tracker')}{importResults.remaining}</p>
                                )}
                            </div>
                        </CardBody>
                    </Card>
                )}

                <div style={{ marginTop: '20px' }}>
                    {importStatus === 'idle' && (
                        <Button
                            variant="primary"
                            onClick={startImport}
                        >
                            {__('Start Import', 'gt-mention-tracker')}
                        </Button>
                    )}
                    
                    {importStatus === 'processing' && (
                        <Button
                            variant="primary"
                            disabled={true}
                        >
                            {__('Processing...', 'gt-mention-tracker')}
                        </Button>
                    )}
                    
                    {importStatus === 'paused' && (
                        <Button
                            variant="primary"
                            onClick={continueImport}
                        >
                            {__('Continue Import', 'gt-mention-tracker')}
                        </Button>
                    )}
                    
                    {(importStatus === 'completed' || importStatus === 'error') && (
                        <Button
                            variant="secondary"
                            onClick={resetImport}
                        >
                            {__('Reset', 'gt-mention-tracker')}
                        </Button>
                    )}
                </div>

                <div style={{ marginTop: '20px', padding: '15px', backgroundColor: '#fff3cd', border: '1px solid #ffeaa7', borderRadius: '4px' }}>
                    <h3>⚠️ {__('Important Notes:', 'gt-mention-tracker')}</h3>
                    <ul>
                        <li>{__('This process uses OpenAI API and will consume tokens', 'gt-mention-tracker')}</li>
                        <li>{__('Large imports may take considerable time', 'gt-mention-tracker')}</li>
                        <li>{__('Use smaller batch sizes for better reliability', 'gt-mention-tracker')}</li>
                        <li>{__('The process can be safely interrupted and resumed', 'gt-mention-tracker')}</li>
                        <li>{__('Duplicate mentions will be automatically detected and skipped', 'gt-mention-tracker')}</li>
                    </ul>
                </div>
            </div>
        </div>
    );
};

export default ImportPage;
/**
 * SettingsPage Component
 * 
 * Settings configuration for API keys and automation
 */

import { useState, useEffect } from '@wordpress/element';
import { 
    TextControl, 
    ToggleControl, 
    RangeControl, 
    Card, 
    CardHeader, 
    CardBody, 
    Button,
    Notice 
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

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

    // Load settings on mount
    useEffect(() => {
        loadSettings();
    }, []);

    const loadSettings = async () => {
        setLoading(true);
        try {
            if (!window.gtAdminData) {
                throw new Error('gtAdminData not available');
            }
            
            const response = await fetch(`${window.gtAdminData.ajaxUrl}?action=gt_get_settings&nonce=${window.gtAdminData.nonce}`);
            const result = await response.json();
            
            if (result.success) {
                setSettings(prevSettings => ({ ...prevSettings, ...result.data }));
            } else {
                setNotice({ type: 'error', message: result.data || __('Failed to load settings', 'gt-mention-tracker') });
            }
        } catch (error) {
            console.error('GT Settings - Load error:', error);
            setNotice({ type: 'error', message: __('Failed to load settings: ', 'gt-mention-tracker') + error.message });
        } finally {
            setLoading(false);
        }
    };

    const saveSettings = async () => {
        setSaving(true);
        try {
            console.log('GT Settings - Saving settings:', settings);
            console.log('GT Settings - gtAdminData:', window.gtAdminData);
            
            if (!window.gtAdminData) {
                throw new Error('gtAdminData not available - WordPress admin data not loaded');
            }
            
            const response = await fetch(window.gtAdminData.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'gt_save_settings',
                    nonce: window.gtAdminData.nonce,
                    settings: JSON.stringify(settings)
                })
            });

            console.log('GT Settings - Response status:', response.status);
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const result = await response.json();
            console.log('GT Settings - Response data:', result);
            
            if (result.success) {
                setNotice({ type: 'success', message: result.data.message || __('Settings saved successfully!', 'gt-mention-tracker') });
            } else {
                console.error('GT Settings - Save failed:', result);
                setNotice({ type: 'error', message: result.data || __('Failed to save settings', 'gt-mention-tracker') });
            }
        } catch (error) {
            console.error('GT Settings - Save error:', error);
            setNotice({ type: 'error', message: __('Error saving settings: ', 'gt-mention-tracker') + error.message });
        } finally {
            setSaving(false);
        }
    };

    const testTwitterConnection = async () => {
        setTestingConnection(true);
        setConnectionStatus(null);
        
        try {
            const response = await fetch(window.gtAdminData.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'gt_test_twitter_connection',
                    nonce: window.gtAdminData.nonce
                })
            });

            const result = await response.json();
            
            if (result.success) {
                setConnectionStatus({ 
                    type: 'success', 
                    message: __('Twitter connection successful!', 'gt-mention-tracker'),
                    user: result.data.user
                });
            } else {
                setConnectionStatus({ 
                    type: 'error', 
                    message: result.data || __('Connection failed', 'gt-mention-tracker')
                });
            }
        } catch (error) {
            setConnectionStatus({ 
                type: 'error', 
                message: __('Error testing connection: ', 'gt-mention-tracker') + error.message 
            });
        } finally {
            setTestingConnection(false);
        }
    };

    const handleSettingChange = (key, value) => {
        setSettings(prev => ({ ...prev, [key]: value }));
    };

    if (loading) {
        return <div className="gt-loading">{__('Loading settings...', 'gt-mention-tracker')}</div>;
    }

    return (
        <div className="gt-settings-page">
            <div className="wrap">
                <h1>{__('GT Mention Tracker Settings', 'gt-mention-tracker')}</h1>
                
                {notice && (
                    <Notice
                        status={notice.type}
                        isDismissible={true}
                        onRemove={() => setNotice(null)}
                    >
                        {notice.message}
                    </Notice>
                )}

                {/* OpenAI Settings */}
                <Card>
                    <CardHeader>
                        <h2>{__('OpenAI API Configuration', 'gt-mention-tracker')}</h2>
                    </CardHeader>
                    <CardBody>
                        <p>{__('Configure OpenAI API for content parsing and social post generation.', 'gt-mention-tracker')}</p>
                        <TextControl
                            label={__('OpenAI API Key', 'gt-mention-tracker')}
                            type="password"
                            value={settings.gt_openai_api_key}
                            onChange={(value) => handleSettingChange('gt_openai_api_key', value)}
                            help={__('Get your API key from https://platform.openai.com/api-keys', 'gt-mention-tracker')}
                        />
                    </CardBody>
                </Card>

                {/* Twitter API Settings */}
                <Card>
                    <CardHeader>
                        <h2>{__('Twitter API Configuration', 'gt-mention-tracker')}</h2>
                    </CardHeader>
                    <CardBody>
                        <p>{__('Configure Twitter API credentials for social media posting.', 'gt-mention-tracker')}</p>
                        
                        <TextControl
                            label={__('API Key (Consumer Key)', 'gt-mention-tracker')}
                            type="password"
                            value={settings.gt_twitter_api_key}
                            onChange={(value) => handleSettingChange('gt_twitter_api_key', value)}
                        />
                        
                        <TextControl
                            label={__('API Secret (Consumer Secret)', 'gt-mention-tracker')}
                            type="password"
                            value={settings.gt_twitter_api_secret}
                            onChange={(value) => handleSettingChange('gt_twitter_api_secret', value)}
                        />
                        
                        <TextControl
                            label={__('Access Token', 'gt-mention-tracker')}
                            type="password"
                            value={settings.gt_twitter_access_token}
                            onChange={(value) => handleSettingChange('gt_twitter_access_token', value)}
                        />
                        
                        <TextControl
                            label={__('Access Token Secret', 'gt-mention-tracker')}
                            type="password"
                            value={settings.gt_twitter_access_token_secret}
                            onChange={(value) => handleSettingChange('gt_twitter_access_token_secret', value)}
                        />
                        
                        <TextControl
                            label={__('Bearer Token (Optional)', 'gt-mention-tracker')}
                            type="password"
                            value={settings.gt_twitter_bearer_token}
                            onChange={(value) => handleSettingChange('gt_twitter_bearer_token', value)}
                            help={__('Used for rate limit monitoring', 'gt-mention-tracker')}
                        />
                        
                        <div style={{ marginTop: '20px' }}>
                            <Button
                                variant="secondary"
                                onClick={testTwitterConnection}
                                isBusy={testingConnection}
                                disabled={!settings.gt_twitter_api_key || !settings.gt_twitter_api_secret}
                            >
                                {testingConnection ? __('Testing...', 'gt-mention-tracker') : __('Test Connection', 'gt-mention-tracker')}
                            </Button>
                        </div>
                        
                        {connectionStatus && (
                            <div 
                                className={`gt-connection-status ${connectionStatus.type}`}
                                style={{ marginTop: '10px', padding: '10px', border: '1px solid #ccc', borderRadius: '4px' }}
                            >
                                <strong>{connectionStatus.type === 'success' ? '✅ ' : '❌ '}</strong>
                                {connectionStatus.message}
                                {connectionStatus.user && (
                                    <div style={{ marginTop: '5px', fontSize: '0.9em' }}>
                                        {__('Connected as: ', 'gt-mention-tracker')}{connectionStatus.user.name || connectionStatus.user.username}
                                    </div>
                                )}
                            </div>
                        )}
                    </CardBody>
                </Card>

                {/* Automation Settings */}
                <Card>
                    <CardHeader>
                        <h2>{__('Automation Settings', 'gt-mention-tracker')}</h2>
                    </CardHeader>
                    <CardBody>
                        <ToggleControl
                            label={__('Auto-process newsletters', 'gt-mention-tracker')}
                            checked={settings.gt_auto_process_newsletters}
                            onChange={(value) => handleSettingChange('gt_auto_process_newsletters', value)}
                            help={__('Automatically parse newsletter content when published', 'gt-mention-tracker')}
                        />
                        
                        <ToggleControl
                            label={__('Auto-generate social posts', 'gt-mention-tracker')}
                            checked={settings.gt_auto_generate_social_posts}
                            onChange={(value) => handleSettingChange('gt_auto_generate_social_posts', value)}
                            help={__('Automatically generate social media drafts for approved mentions', 'gt-mention-tracker')}
                        />
                        
                        <RangeControl
                            label={__('Default social post delay (minutes)', 'gt-mention-tracker')}
                            value={settings.gt_default_social_delay}
                            onChange={(value) => handleSettingChange('gt_default_social_delay', value)}
                            min={5}
                            max={120}
                            help={__('Time between scheduled social media posts', 'gt-mention-tracker')}
                        />
                    </CardBody>
                </Card>

                {/* Twitter Setup Instructions */}
                <Card>
                    <CardHeader>
                        <h2>{__('Twitter Setup Instructions', 'gt-mention-tracker')}</h2>
                    </CardHeader>
                    <CardBody>
                        <ol>
                            <li>
                                {__('Go to ', 'gt-mention-tracker')}
                                <a 
                                    href="https://developer.twitter.com/" 
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    developer.twitter.com
                                </a>
                                {__(' and create a new app', 'gt-mention-tracker')}
                            </li>
                            <li>{__('Generate API Keys and Access Tokens', 'gt-mention-tracker')}</li>
                            <li>{__('Copy the credentials to the fields above', 'gt-mention-tracker')}</li>
                            <li>{__('Ensure your app has "Read and Write" permissions', 'gt-mention-tracker')}</li>
                            <li>{__('Test the connection using the button above', 'gt-mention-tracker')}</li>
                        </ol>
                        <div style={{ marginTop: '15px', padding: '10px', backgroundColor: '#f0f6fc', border: '1px solid #d1ecf1', borderRadius: '4px' }}>
                            <strong>{__('Rate Limits:', 'gt-mention-tracker')}</strong>
                            <ul style={{ marginTop: '5px' }}>
                                <li>{__('Tweet creation: 300 per 15 minutes', 'gt-mention-tracker')}</li>
                                <li>{__('Tweet deletion: 300 per 15 minutes', 'gt-mention-tracker')}</li>
                                <li>{__('Media upload: 300 per 15 minutes', 'gt-mention-tracker')}</li>
                            </ul>
                        </div>
                    </CardBody>
                </Card>

                {/* Save Button */}
                <div style={{ marginTop: '30px' }}>
                    <Button
                        variant="primary"
                        onClick={saveSettings}
                        isBusy={saving}
                        style={{ marginRight: '10px' }}
                    >
                        {saving ? __('Saving...', 'gt-mention-tracker') : __('Save Settings', 'gt-mention-tracker')}
                    </Button>
                    
                    <Button
                        variant="secondary"
                        onClick={loadSettings}
                    >
                        {__('Reset', 'gt-mention-tracker')}
                    </Button>
                </div>
            </div>
        </div>
    );
};

export default SettingsPage;
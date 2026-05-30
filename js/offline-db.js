// js/offline-db.js - IndexedDB wrapper for offline storage

const DB_NAME = 'GovPayKioskDB';
const DB_VERSION = 1;

let db = null;

// Open database connection
function openDB() {
    return new Promise((resolve, reject) => {
        if (db && db.name === DB_NAME) {
            resolve(db);
            return;
        }
        
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        
        request.onerror = () => reject(request.error);
        request.onsuccess = () => {
            db = request.result;
            resolve(db);
        };
        
        request.onupgradeneeded = (event) => {
            const database = event.target.result;
            
            // Store for pending transactions (offline payments)
            if (!database.objectStoreNames.contains('pending_transactions')) {
                const pendingStore = database.createObjectStore('pending_transactions', 
                    { keyPath: 'id', autoIncrement: true });
                pendingStore.createIndex('created_at', 'created_at');
                pendingStore.createIndex('synced', 'synced');
            }
            
            // Store for offline client registry (NIN -> client data)
            if (!database.objectStoreNames.contains('offline_clients')) {
                const clientsStore = database.createObjectStore('offline_clients', 
                    { keyPath: 'nin' });
                clientsStore.createIndex('phone', 'phone');
                clientsStore.createIndex('last_updated', 'last_updated');
            }
            
            // Store for verification cache (NIN -> verification result)
            if (!database.objectStoreNames.contains('verification_cache')) {
                const cacheStore = database.createObjectStore('verification_cache', 
                    { keyPath: 'nin' });
                cacheStore.createIndex('expires_at', 'expires_at');
            }
            
            // Store for failed API calls queue
            if (!database.objectStoreNames.contains('api_queue')) {
                const queueStore = database.createObjectStore('api_queue', 
                    { keyPath: 'id', autoIncrement: true });
                queueStore.createIndex('created_at', 'created_at');
                queueStore.createIndex('retry_count', 'retry_count');
            }
            
            // Store for kiosk session
            if (!database.objectStoreNames.contains('kiosk_session')) {
                database.createObjectStore('kiosk_session', 
                    { keyPath: 'key' });
            }
        };
    });
}

// Save pending transaction (when offline)
async function savePendingTransaction(transactionData) {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['pending_transactions'], 'readwrite');
        const store = transaction.objectStore('pending_transactions');
        
        const pendingRecord = {
            ...transactionData,
            created_at: new Date().toISOString(),
            synced: false,
            retry_count: 0
        };
        
        const request = store.add(pendingRecord);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Get all pending transactions
async function getPendingTransactions() {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['pending_transactions'], 'readonly');
        const store = transaction.objectStore('pending_transactions');
        const index = store.index('synced');
        const request = index.getAll(IDBKeyRange.only(false));
        
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Mark transaction as synced
async function markTransactionSynced(id) {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['pending_transactions'], 'readwrite');
        const store = transaction.objectStore('pending_transactions');
        const request = store.get(id);
        
        request.onsuccess = () => {
            const record = request.result;
            if (record) {
                record.synced = true;
                record.synced_at = new Date().toISOString();
                store.put(record);
            }
            resolve();
        };
        request.onerror = () => reject(request.error);
    });
}

// Save client to offline registry
async function saveOfflineClient(nin, clientData) {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['offline_clients'], 'readwrite');
        const store = transaction.objectStore('offline_clients');
        
        const record = {
            nin: nin,
            ...clientData,
            last_updated: new Date().toISOString()
        };
        
        const request = store.put(record);
        request.onsuccess = () => resolve();
        request.onerror = () => reject(request.error);
    });
}

// Get client from offline registry
async function getOfflineClient(nin) {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['offline_clients'], 'readonly');
        const store = transaction.objectStore('offline_clients');
        const request = store.get(nin);
        
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Save verification to cache (valid for 7 days)
async function cacheVerification(nin, verificationData) {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['verification_cache'], 'readwrite');
        const store = transaction.objectStore('verification_cache');
        
        // Cache expires in 7 days
        const expiresAt = new Date();
        expiresAt.setDate(expiresAt.getDate() + 7);
        
        const record = {
            nin: nin,
            ...verificationData,
            expires_at: expiresAt.toISOString()
        };
        
        const request = store.put(record);
        request.onsuccess = () => resolve();
        request.onerror = () => reject(request.error);
    });
}

// Get cached verification
async function getCachedVerification(nin) {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['verification_cache'], 'readonly');
        const store = transaction.objectStore('verification_cache');
        const request = store.get(nin);
        
        request.onsuccess = () => {
            const result = request.result;
            if (result && new Date(result.expires_at) > new Date()) {
                resolve(result);
            } else {
                resolve(null);
            }
        };
        request.onerror = () => reject(request.error);
    });
}

// Add to API queue (for retry when online)
async function queueApiCall(endpoint, method, data, priority = 1) {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['api_queue'], 'readwrite');
        const store = transaction.objectStore('api_queue');
        
        const record = {
            endpoint: endpoint,
            method: method,
            data: data,
            created_at: new Date().toISOString(),
            retry_count: 0,
            priority: priority,
            status: 'pending'
        };
        
        const request = store.add(record);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Get queued API calls
async function getQueuedApiCalls() {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['api_queue'], 'readonly');
        const store = transaction.objectStore('api_queue');
        const index = store.index('retry_count');
        const request = index.getAll();
        
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Remove from API queue after success
async function removeQueuedApiCall(id) {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['api_queue'], 'readwrite');
        const store = transaction.objectStore('api_queue');
        const request = store.delete(id);
        
        request.onsuccess = () => resolve();
        request.onerror = () => reject(request.error);
    });
}

// Save kiosk session data (login info for offline)
async function saveKioskSession(sessionData) {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['kiosk_session'], 'readwrite');
        const store = transaction.objectStore('kiosk_session');
        
        const record = {
            key: 'current_session',
            ...sessionData,
            updated_at: new Date().toISOString()
        };
        
        const request = store.put(record);
        request.onsuccess = () => resolve();
        request.onerror = () => reject(request.error);
    });
}

// Get kiosk session
async function getKioskSession() {
    const database = await openDB();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(['kiosk_session'], 'readonly');
        const store = transaction.objectStore('kiosk_session');
        const request = store.get('current_session');
        
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

// Clear all offline data (on logout)
async function clearOfflineData() {
    const database = await openDB();
    const stores = ['pending_transactions', 'offline_clients', 'verification_cache', 'api_queue', 'kiosk_session'];
    
    for (const storeName of stores) {
        const transaction = database.transaction([storeName], 'readwrite');
        const store = transaction.objectStore(storeName);
        await store.clear();
    }
}

// Sync pending transactions with remote server
async function syncWithServer() {
    if (!navigator.onLine) {
        console.log('Offline: Cannot sync');
        return false;
    }
    
    const pendingTransactions = await getPendingTransactions();
    const queuedCalls = await getQueuedApiCalls();
    
    if (pendingTransactions.length === 0 && queuedCalls.length === 0) {
        return true;
    }
    
    console.log(`Syncing ${pendingTransactions.length} transactions and ${queuedCalls.length} API calls`);
    
    // Process queued API calls first
    for (const call of queuedCalls) {
        try {
            const response = await fetch(call.endpoint, {
                method: call.method,
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(call.data)
            });
            
            if (response.ok) {
                await removeQueuedApiCall(call.id);
            } else if (call.retry_count < 5) {
                // Increment retry count and keep in queue
                call.retry_count++;
                // Update in DB
            }
        } catch (error) {
            console.error('Sync failed for call:', call.id, error);
        }
    }
    
    // Process pending transactions
    for (const transaction of pendingTransactions) {
        try {
            const response = await fetch('/api/sync-transaction.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(transaction)
            });
            
            if (response.ok) {
                await markTransactionSynced(transaction.id);
            }
        } catch (error) {
            console.error('Sync failed for transaction:', transaction.id, error);
        }
    }
    
    // Sync offline clients registry from server
    await syncOfflineClients();
    
    return true;
}

// Download client registry for offline use
async function syncOfflineClients() {
    if (!navigator.onLine) return;
    
    try {
        const response = await fetch('/api/get-offline-clients.php');
        const clients = await response.json();
        
        if (clients.success && clients.data) {
            for (const client of clients.data) {
                await saveOfflineClient(client.nin, client);
            }
        }
    } catch (error) {
        console.error('Failed to sync offline clients:', error);
    }
}

// Listen for online/offline events
window.addEventListener('online', () => {
    console.log('Back online! Syncing data...');
    syncWithServer();
});

window.addEventListener('offline', () => {
    console.log('Offline mode active');
    showOfflineNotification();
});

// Export functions
window.OfflineDB = {
    openDB,
    savePendingTransaction,
    getPendingTransactions,
    markTransactionSynced,
    saveOfflineClient,
    getOfflineClient,
    cacheVerification,
    getCachedVerification,
    queueApiCall,
    getQueuedApiCalls,
    removeQueuedApiCall,
    saveKioskSession,
    getKioskSession,
    clearOfflineData,
    syncWithServer
};
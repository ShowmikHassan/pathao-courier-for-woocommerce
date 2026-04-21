
window.LocationDataManager = {
    stores: null,
    cities: null,
    zones: {}, // Cache zones by cityId
    areas: {}, // Cache areas by zoneId

    CACHE_KEY: 'ptc_location_data',

    _storesPromise: null,
    _citiesPromise: null,
    _zonesPromises: {},
    _areasPromises: {},

    normalize(name) {
        return name ? name.trim().toLowerCase() : '';
    },
    async processBatch(items, batchSize, processFn) {
        const results = [];
        for (let i = 0; i < items.length; i += batchSize) {
            const batch = items.slice(i, i + batchSize);
            const batchResults = await Promise.all(batch.map(item => processFn(item)));
            results.push(...batchResults);
        }
        return results;
    },

    loadFromStorage() {
        try {
            const cached = localStorage.getItem(this.CACHE_KEY);
            if (!cached) return false;

            const data = JSON.parse(cached);

            this.cities = data.cities;
            this.zones = data.zones;
            this.areas = data.areas;
            return true;
        } catch (e) {
            console.error('Failed to load location data from storage', e);
            return false;
        }
    },

    saveToStorage() {
        try {
            const data = {
                timestamp: Date.now(),
                cities: this.cities,
                zones: this.zones,
                areas: this.areas
            };
            localStorage.setItem(this.CACHE_KEY, JSON.stringify(data));
        } catch (e) {
            console.error('Failed to save location data to storage', e);
        }
    },

    async fetchAllWithProgress(onProgress) {
        // 1. Fetch Cities
        onProgress(0, 100, 'Fetching cities...');
        const cities = await this.getCities();
        if (!cities || cities.length === 0) {
            onProgress(100, 100, 'No cities found.');
            return;
        }

        // 2. Fetch Zones
        const totalCities = cities.length;
        let citiesProcessed = 0;

        const allZones = await this.processBatch(cities, 5, async (city) => {
            try {
                const zones = await this.getZones(city.id);
                citiesProcessed++;
                const percent = Math.round((citiesProcessed / totalCities) * 40); // Cities = 40% of progress
                onProgress(percent, 100, `Fetching zones for ${city.name}...`);
                return { cityId: city.id, zones };
            } catch (e) {
                console.error(`Failed to fetch zones for city ${city.id}`, e);
                return { cityId: city.id, zones: [] };
            }
        });

        // Flatten zones list
        const zonesToFetch = allZones.flatMap(item => item.zones);
        const totalZones = zonesToFetch.length;
        let zonesProcessed = 0;

        // 3. Fetch Areas
        await this.processBatch(zonesToFetch, 5, async (zone) => {
            try {
                await this.getAreas(zone.id);
                zonesProcessed++;
                const percent = 40 + Math.round((zonesProcessed / totalZones) * 50); // Areas = 50% of progress
                onProgress(percent, 100, `Fetching areas for ${zone.name}...`);
            } catch (e) {
                console.error(`Failed to fetch areas for zone ${zone.id}`, e);
            }
        });

        // 4. Fetch Stores
        onProgress(90, 100, 'Fetching stores...');
        await this.getStores();

        // 5. Save
        onProgress(95, 100, 'Saving to local storage...');
        this.saveToStorage();

        onProgress(100, 100, 'Complete!');
    },

    async fetchAll() {
        if (this.loadFromStorage()) {
            if (!this.stores) await this.getStores();
            return;
        }
        await this.fetchAllWithProgress(() => { });
    },

    getStores() {
        if (this.stores) return Promise.resolve(this.stores);
        if (this._storesPromise) return this._storesPromise;

        this._storesPromise = new Promise((resolve, reject) => {
            jQuery.post(ajaxurl, { action: 'get_stores' })
                .done(response => {
                    this.stores = response?.data.map(store => ({
                        id: store.store_id,
                        name: store.store_name,
                        is_default_store: store.is_default_store,
                        is_active: store.is_active,
                        selected: store.is_default_store
                    }));
                    resolve(this.stores);
                })
                .fail(err => {
                    this._storesPromise = null;
                    reject(err);
                });
        });
        return this._storesPromise;
    },

    getCities() {
        if (this.cities) return Promise.resolve(this.cities);
        if (this._citiesPromise) return this._citiesPromise;

        this._citiesPromise = new Promise((resolve, reject) => {
            jQuery.post(ajaxurl, { action: 'get_cities' })
                .done(response => {
                    this.cities = response?.data.map(city => ({
                        id: city?.city_id,
                        name: city?.city_name
                    }));
                    resolve(this.cities);
                })
                .fail(err => {
                    this._citiesPromise = null;
                    reject(err);
                });
        });
        return this._citiesPromise;
    },

    getZones(cityId) {
        if (!cityId) return Promise.resolve([]);
        if (this.zones[cityId]) return Promise.resolve(this.zones[cityId]);
        if (this._zonesPromises[cityId]) return this._zonesPromises[cityId];

        this._zonesPromises[cityId] = new Promise((resolve, reject) => {
            jQuery.post(ajaxurl, {
                action: 'get_zones',
                city_id: cityId
            })
                .done(response => {
                    const zonesData = response?.data || [];
                    const zones = Array.isArray(zonesData) ? zonesData.map(zone => ({
                        id: zone?.zone_id,
                        name: zone?.zone_name
                    })) : [];
                    this.zones[cityId] = zones;
                    resolve(zones);
                })
                .fail(err => {
                    delete this._zonesPromises[cityId];
                    reject(err);
                });
        });
        return this._zonesPromises[cityId];
    },

    getAreas(zoneId) {
        if (!zoneId) return Promise.resolve([]);
        if (this.areas[zoneId]) return Promise.resolve(this.areas[zoneId]);
        if (this._areasPromises[zoneId]) return this._areasPromises[zoneId];

        this._areasPromises[zoneId] = new Promise((resolve, reject) => {
            jQuery.post(ajaxurl, {
                action: 'get_areas',
                zone_id: zoneId
            })
                .done(response => {
                    const areasData = response?.data || [];
                    const areas = Array.isArray(areasData) ? areasData.map(area => ({
                        id: area?.area_id,
                        name: area?.area_name
                    })) : [];
                    this.areas[zoneId] = areas;
                    resolve(areas);
                })
                .fail(err => {
                    delete this._areasPromises[zoneId];
                    reject(err);
                });
        });
        return this._areasPromises[zoneId];
    },

    levenshtein(s1, s2) {
        if (!s1 || !s2) return Math.max(s1?.length || 0, s2?.length || 0);
        let m = s1.length, n = s2.length;
        let d = Array.from(Array(m + 1), () => Array(n + 1).fill(0));
        for (let i = 0; i <= m; i++) d[i][0] = i;
        for (let j = 0; j <= n; j++) d[0][j] = j;
        for (let j = 1; j <= n; j++) {
            for (let i = 1; i <= m; i++) {
                if (s1[i - 1] === s2[j - 1]) d[i][j] = d[i - 1][j - 1];
                else d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + 1);
            }
        }
        return d[m][n];
    },

    /**
     * Match address text against Pathao location items.
     * Scoring: exact phrase=500+, intersection=200+
     */
    findBestMatch(query, items, threshold = 50) {
        if (!query || !items || !items.length) return null;
        
        const sanitize = str => String(str).toLowerCase().replace(/[^a-z0-9]/g, ' ').replace(/\s+/g, ' ').trim();
        const queryClean = sanitize(query);
        const queryWords = queryClean.split(' ').filter(w => w.length > 0);

        if (queryWords.length === 0) return null;

        let bestMatch = null;
        let bestScore = 0;

        for (const item of items) {
            if (!item.name) continue;
            const targetClean = sanitize(item.name);
            const targetWords = targetClean.split(' ').filter(w => w.length > 0);
            
            let sigTargetWords = targetWords.filter(w => w.length > 1 || /^[0-9]$/.test(w));
            if (sigTargetWords.length === 0) sigTargetWords = targetWords;
            
            let itemScore = 0;

            if (queryClean.includes(targetClean)) {
                itemScore = 500 + targetClean.length;
            } else if (targetClean.includes(queryClean)) {
                itemScore = 400 + queryClean.length;
            } else {
                let matchedWords = 0;
                let totalWords = sigTargetWords.length;
                let fuzzyScoreSum = 0;
                
                for (let tw of sigTargetWords) {
                    if (queryWords.includes(tw)) {
                        matchedWords++;
                        fuzzyScoreSum += 100;
                    } else {
                        let bestWordFuzzy = 0;
                        for (let qw of queryWords) {
                            if (qw.length < 3 && tw.length < 3) continue;
                            let lenRatio = Math.min(qw.length, tw.length) / Math.max(qw.length, tw.length);
                            if (lenRatio < 0.7) continue;
                            
                            let dist = this.levenshtein(tw, qw);
                            let maxLen = Math.max(tw.length, qw.length);
                            let sim = ((maxLen - dist) / maxLen) * 100;
                            if (sim > bestWordFuzzy) bestWordFuzzy = sim;
                        }
                        if (bestWordFuzzy >= 75) {
                            matchedWords++;
                            fuzzyScoreSum += bestWordFuzzy;
                        }
                    }
                }
                
                let matchRatio = matchedWords / totalWords;
                if (matchRatio > 0.5) { 
                    let avgSim = fuzzyScoreSum / totalWords;
                    itemScore = 100 + avgSim + (matchRatio * 50) + (matchedWords * 5);
                }
            }

            if (itemScore > bestScore) {
                bestScore = itemScore;
                bestMatch = item;
            }
        }

        return bestScore >= 200 ? bestMatch : null;
    }
};

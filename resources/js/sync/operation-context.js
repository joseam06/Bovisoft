// Advisory, never authorization. Stored once with each new queue entry;
// deliberately separate from the immutable domain wire and its receipt hash.
export const operationContext=online=>({version:1,origin:online?'online':'offline',executed_at:new Date().toISOString()});

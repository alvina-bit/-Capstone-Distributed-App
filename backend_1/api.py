from serpapi import GoogleSearch

def get_events(city="Newark, NJ"):
    params = {
        "api_key": "9175bde6ea9b6ce192f5285d20808ead49cd9878c0b5f029bfd4491e56ad879b",
        "engine": "google_events",
        "q": f"events in {Newark}",
        "hl": "en",
        "gl": "us",
    }
    search = GoogleSearch(params)
    results = search.get_dict()
    return results.get("events_results", [])


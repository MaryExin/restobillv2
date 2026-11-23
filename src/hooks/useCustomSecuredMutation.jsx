import { standaloneFetch } from "../utils/standaloneFetch";
import { readApiJsonResponse } from "../utils/apiJsonResponse";
import { useMutation } from "@tanstack/react-query";

// const queryClient = useQueryClient();

const postData = async (urls, dataObj, options = {}) => {
  const response = await standaloneFetch(urls, {
    method: "POST",
    headers: {
      ...options.headers,
      Authorization: "Bearer " + localStorage.getItem("access_token"),
    },
    body: JSON.stringify(dataObj),
  });
  return readApiJsonResponse(response, { saving: true });
};

export const useCustomSecuredMutation = (urls, options = {}) =>
  useMutation((dataObj) => postData(urls, dataObj, options));
